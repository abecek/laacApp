#!/usr/bin/env python3
"""Reproduce the public Blade inventories using Git and the Python standard library."""

import bisect
import hashlib
import re
import subprocess
import sys
from collections import defaultdict
from pathlib import Path

OUTPUT = Path(__file__).resolve().parent
ROOT = OUTPUT.parents[1]
ATTRIBUTE = re.compile(r'''(?<![\w:.-])((?:x-bind:|:)?class)\s*=\s*(["'])''')
STRING = re.compile(r'''"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*' ''', re.S | re.X)
ECHO = re.compile(r'\{\{\{.*?\}\}\}|\{\{.*?\}\}|\{!!.*?!!\}', re.S)
MAP = re.compile(r'(?:@class|->class)\s*\(')
CLASS_KEY = re.compile(r'''['"]class['"]\s*=>\s*''')
PHP = re.compile(r'@php\b(?!\s*\()(?P<block>.*?)@endphp|<\?php(?P<inline>.*?)\?>', re.S)
CONTROL = re.compile(r'<(a|button|input|select|textarea|dialog|table|summary|x-forms\.[\w.-]+)\b')
INLINE_STYLE = re.compile(
    r'''(?<![\w:.-])(?:x-bind:|:)?style\s*=|@style\s*\(|<style\b|\b(?:stroke|fill)=["']#[a-f0-9]{3,8}''',
    re.I,
)
COLOR = re.compile(
    r'^(?:bg|text|border|ring|outline|decoration|divide|fill|stroke|accent|from|via|to|caret|shadow|placeholder)-'
    r'(?:(?:[a-z]+-)?\d{2,3}(?:/\d+)?|(?:black|white|current|transparent|inherit)(?:/\d+)?)$'
)
UTILITY = re.compile(
    r'^(?:bg-|text-|border(?:-|$)|ring(?:-|$)|outline(?:-|$)|rounded(?:-|$)|shadow(?:-|$)|divide-|'
    r'opacity-|p[trblxyse]?-[\d\[]|m[trblxyse]?-(?:[\d\[]|auto)|(?:min-|max-)?[wh]-|size-|'
    r'font-|leading-|tracking-|line-clamp-|grid(?:-|$)|flex(?:-|$)|items-|justify-|gap-|space-|'
    r'block$|hidden$|inline(?:-|$)|table(?:-|$)|sr-only$|not-sr-only$|overflow-|overscroll-|'
    r'relative$|absolute$|fixed$|sticky$|inset-|top-|right-|bottom-|left-|basis-|grow|shrink|'
    r'cursor-|pointer-events-|transition|duration-|motion-|translate-|rotate-|scale-|'
    r'break-|truncate$|whitespace-|wrap-|select-|object-|aspect-|z-|order-|col-|row-|'
    r'uppercase$|lowercase$|(?:no-)?underline|decoration-|list-|container|@container|'
    r'place-|content-|align-|self-|isolate$|antialiased$|tabular-nums$|appearance-|resize|'
    r'group(?:[/\-]|$)|peer(?:[/\-]|$)|animate-|accent-|fill-|stroke-|from-|via-|to-|'
    r'visible$|invisible$|snap-|touch-|blur|backdrop|scroll|transform|\[|fi-|laac-|theme-scrollbar$)'
)


def utility_base(token):
    """Split Tailwind variants without splitting colons in arbitrary values."""
    depth = 0
    boundary = 0
    for index, character in enumerate(token):
        if character == '[':
            depth += 1
        elif character == ']':
            depth -= 1
        elif character == ':' and depth == 0:
            boundary = index + 1
    return token[boundary:].lstrip('!-')


def family(token):
    base = utility_base(token)
    if base in {'sr-only', 'not-sr-only'}:
        return 'Accessibility'
    if COLOR.match(base) or base.startswith(('bg-[', 'text-[#', 'border-[#', 'fill-[#', 'stroke-[#')):
        return 'Palette and gradients'
    if base.startswith(('border', 'rounded', 'ring', 'outline', 'shadow', 'drop-shadow', 'divide-', 'backdrop-')):
        return 'Borders, radii, focus and elevation'
    if base.startswith((
        'text-', 'font-', 'leading-', 'tracking-', 'decoration-', 'underline', 'no-underline', 'line-clamp-',
        'tabular-', 'antialiased', 'wrap-', 'break-', 'whitespace-',
    )) or base in {'uppercase', 'lowercase', 'capitalize', 'truncate', 'normal-case', 'italic', 'not-italic'}:
        return 'Typography and text flow'
    if re.match(r'^(?:[pm][trblxyse]?|gap(?:-[xy])?|space-[xy])-', base):
        return 'Spacing'
    if re.match(r'^(?:(?:min-|max-)?[wh]|size|aspect|basis)-', base):
        return 'Control and container sizing'
    if base.startswith((
        'transition', 'duration-', 'delay-', 'ease-', 'transform', 'translate-', 'scale-', 'rotate-',
        'animate-', 'opacity-', 'cursor-', 'pointer-events-', 'select-', 'touch-', 'appearance-', 'resize',
    )):
        return 'Motion and interaction'
    if base.startswith(('theme-scrollbar', 'overflow-', 'overscroll-', 'scroll-', 'snap-')):
        return 'Overflow and scrolling'
    if base.startswith(('bg-', 'object-', 'fill-', 'stroke-', 'accent-', 'caret-', 'mix-blend-')):
        return 'Media and native controls'
    if UTILITY.match(base) and not base.startswith(('fi-', 'laac-', 'group', 'peer')):
        return 'Layout and responsive structure'
    return 'Component classes and runtime hooks'


def public_scope(path):
    if path.startswith('resources/views/themes/'):
        return 'Public theme'
    if path.startswith('resources/views/livewire/public/'):
        return 'Public Livewire'
    if path.startswith('resources/views/components/') and not path.endswith('settings-critical-badge.blade.php'):
        return 'Public component'
    if path in {f'resources/views/errors/{name}.blade.php' for name in ('403', '404', 'status')}:
        return 'Public error page'
    return None


def quote_end(source, start, quote):
    cursor = start
    while cursor < len(source):
        if source[cursor] == quote:
            return cursor
        if source[cursor] == '\\':
            cursor += 2
            continue
        echo = ECHO.match(source, cursor) if source[cursor] == '{' else None
        cursor = echo.end() if echo else cursor + 1
    return None


def expression_end(source, start):
    depth = 1
    cursor = start
    while cursor < len(source):
        literal = STRING.match(source, cursor) if source[cursor] in '"\'' else None
        if literal:
            cursor = literal.end()
            continue
        depth += (source[cursor] == '(') - (source[cursor] == ')')
        if depth == 0:
            return cursor
        cursor += 1
    return None


def looks_like_classes(value):
    tokens = value.split()
    return bool(tokens) and all(UTILITY.match(utility_base(token)) for token in tokens)


def analyze(path, source):
    # Keep offsets stable so links point to the source even after removing Blade comments.
    code = re.sub(r'\{\{--.*?--\}\}', lambda match: re.sub(r'[^\n]', ' ', match[0]), source, flags=re.S)
    newlines = [match.start() for match in re.finditer('\n', code)]
    tokens = {}
    dynamics = set()
    controls = defaultdict(list)

    def line(offset):
        return bisect.bisect_left(newlines, offset) + 1

    def capture(value, offset):
        for match in re.finditer(r'\S+', value):
            token = match[0]
            if utility_base(token).startswith('laac-admin-'):
                continue
            without_arbitrary_values = re.sub(r'\[[^\]]*\]', '', token)
            if not re.search(r'[{}<>=]|^[$@][a-z]+\(', without_arbitrary_values):
                position = offset + match.start()
                tokens[position] = (token, line(position))

    def capture_literals(value, offset):
        for literal in STRING.finditer(value):
            if looks_like_classes(literal[0][1:-1]):
                capture(literal[0][1:-1], offset + literal.start() + 1)

    for attribute in ATTRIBUTE.finditer(code):
        end = quote_end(code, attribute.end(), attribute[2])
        if end is None:
            dynamics.add(line(attribute.start()))
            continue
        value = code[attribute.end():end]
        if attribute[1] != 'class':
            dynamics.add(line(attribute.start()))
            capture_literals(value, attribute.end())
            continue
        echoes = list(ECHO.finditer(value))
        directive = re.search(r'@(?:if|else|endif|unless|endunless)\b', value)
        if echoes or directive:
            dynamics.add(line(attribute.start()))
        tail = 0
        for echo in echoes:
            capture(value[tail:echo.start()], attribute.end() + tail)
            capture_literals(echo[0], attribute.end() + echo.start())
            tail = echo.end()
        capture(value[tail:], attribute.end() + tail)
        opening = code.rfind('<', 0, attribute.start())
        control = CONTROL.match(code, opening) if opening >= 0 else None
        if control and not echoes and not directive and '>' not in code[control.end():attribute.start()]:
            controls[control[1]].append((value.split(), line(attribute.start())))

    for match in MAP.finditer(code):
        dynamics.add(line(match.start()))
        end = expression_end(code, match.end())
        if end is not None:
            capture_literals(code[match.end():end], match.end())

    for lookup in CLASS_KEY.finditer(code):
        dynamics.add(line(lookup.start()))
        literal = STRING.match(code, lookup.end())
        if literal:
            capture(literal[0][1:-1], literal.start() + 1)

    # Include class lists held in PHP variables and conditional values inside echoes.
    for block in PHP.finditer(code):
        group = 'block' if block['block'] is not None else 'inline'
        before = len(tokens)
        capture_literals(block[group], block.start(group))
        if len(tokens) != before:
            dynamics.add(line(block.start(group)))

    return {
        'path': path,
        'scope': public_scope(path),
        'tokens': list(tokens.values()),
        'dynamic': sorted(dynamics),
        'inline': sorted({line(match.start()) for match in INLINE_STYLE.finditer(code)}),
        'pinned': sorted({line(match.start()) for match in re.finditer(r'themes\.main\.', code)}),
        'controls': controls,
    }


def ref(path, line=None, label=None):
    fragment = f'#L{line}' if line else ''
    return f'[{label or path}](../../{path}{fragment})'


def code(value):
    return '`' + value.replace('`', '&#96;').replace('|', '&#124;') + '`'


def view_inventory(views, fingerprint):
    groups = defaultdict(list)
    for view in views:
        groups[view['scope']].append(view)

    lines = [
        '# Blade view inventory', '',
        f'Source fingerprint `{fingerprint}` across **{len(views)}** public Blade files. '
        'See the [audit findings](README.md) for the scope, method and migration decisions.', '',
        '| Scope | Views | With palette classes | With dynamic classes | With inline styles | With pinned main views |',
        '| --- | ---: | ---: | ---: | ---: | ---: |',
    ]
    for label, rows in sorted(groups.items()):
        color = sum(any(family(t) == 'Palette and gradients' for t, _ in v['tokens']) for v in rows)
        counts = ' | '.join(str(sum(bool(v[key]) for v in rows)) for key in ('dynamic', 'inline', 'pinned'))
        lines.append(f'| {label} | {len(rows)} | {color} | {counts} |')

    for label, rows in sorted(groups.items()):
        lines.extend([
            '', f'## {label}', '',
            '| Blade view | Unique classes | Palette classes | Dynamic sites | Inline styles | Pinned main views |',
            '| --- | ---: | ---: | --- | --- | --- |',
        ])
        for view in rows:
            path = view['path']
            unique = {token for token, _ in view['tokens']}
            color = sum(family(token) == 'Palette and gradients' for token in unique)
            sites = []
            for key in ('dynamic', 'inline', 'pinned'):
                sites.append(', '.join(ref(path, n, str(n)) for n in view[key]) or '—')
            lines.append(f'| {ref(path, label=path.removeprefix("resources/views/"))} '
                         f'| {len(unique)} | {color} | {" | ".join(sites)} |')
    return '\n'.join(lines) + '\n'


def class_inventory(views, fingerprint):
    index = defaultdict(lambda: defaultdict(set))
    signatures = defaultdict(lambda: defaultdict(list))
    visual = {
        'Palette and gradients', 'Typography and text flow', 'Borders, radii, focus and elevation',
        'Control and container sizing', 'Spacing', 'Motion and interaction',
    }
    for view in views:
        for token, line in view['tokens']:
            index[token][view['path']].add(line)
        for control, instances in view['controls'].items():
            for tokens, line in instances:
                # Outer margins belong to the surrounding layout.
                style = tuple(sorted({t for t in tokens if family(t) in visual
                                      and not re.match(r'^m[trblxyse]?-', utility_base(t))}))
                if style:
                    signatures[control][style].append((view['path'], line))

    groups = defaultdict(list)
    for token in sorted(index):
        groups[family(token)].append(token)
    lines = [
        '# Blade class inventory', '',
        f'Source fingerprint `{fingerprint}`. Counts are distinct **file and line** pairs. '
        'The [view inventory](views.md) lists dynamic sites requiring inspection.', '',
        '| Utility family | Distinct tokens |', '| --- | ---: |',
    ]
    for label, tokens in sorted(groups.items()):
        lines.append(f'| {label} | {len(tokens)} |')

    lines.extend([
        '', '## Repeated control styles', '',
        'Each public signature groups literal class attributes by element and visual utilities. '
        'Outer margins and layout utilities are omitted. Each repeated signature links to its call sites.',
        '', '| Element | Count | Visual classes | Sources |', '| --- | ---: | --- | --- |',
    ])
    for control, styles in sorted(signatures.items()):
        for tokens, occurrences in sorted(styles.items(), key=lambda item: (-len(item[1]), item[0])):
            if len(occurrences) < 2:
                continue
            references = ', '.join(
                ref(path, line, f'{Path(path).name.removesuffix(".blade.php")}:{line}')
                for path, line in occurrences
            )
            lines.append(f'| {code(control)} | {len(occurrences)} | {code(" ".join(tokens))} | {references} |')

    for label, tokens in sorted(groups.items()):
        lines.extend([
            '', f'## {label}', '', '| Token | Lines | Views | Example sources |', '| --- | ---: | ---: | --- |',
        ])
        for token in tokens:
            occurrences = index[token]
            count = sum(len(numbers) for numbers in occurrences.values())
            examples = ', '.join(
                ref(path, min(numbers), f'{Path(path).name.removesuffix(".blade.php")}:{min(numbers)}')
                for path, numbers in list(occurrences.items())[:2]
            )
            lines.append(f'| {code(token)} | {count} | {len(occurrences)} | {examples} |')
    return '\n'.join(lines) + '\n'


def main():
    check = sys.argv[1:] == ['--check']
    if sys.argv[1:] and not check:
        raise SystemExit('Usage: python3 docs/theme-audit/scan.py [--check]')
    command = ['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard', '--', '*.blade.php']
    files = subprocess.check_output(command, cwd=ROOT).decode().split('\0')
    paths = sorted({path for path in files if public_scope(path) and (ROOT / path).is_file()})
    views = []
    digest = hashlib.sha256()
    for path in paths:
        source = (ROOT / path).read_text(encoding='utf-8')
        digest.update(path.encode() + b'\0' + source.encode() + b'\0')
        views.append(analyze(path, source))
    fingerprint = digest.hexdigest()[:16]
    documents = {'views.md': view_inventory(views, fingerprint), 'classes.md': class_inventory(views, fingerprint)}
    for name, document in documents.items():
        target = OUTPUT / name
        if check:
            if not target.is_file() or target.read_text(encoding='utf-8') != document:
                raise SystemExit(f'Stale audit inventory: {target.relative_to(ROOT)}')
        else:
            target.write_text(document, encoding='utf-8', newline='\n')
    print(f'{"Verified" if check else "Indexed"} {len(views)} public Blade views.')


if __name__ == '__main__':
    main()
