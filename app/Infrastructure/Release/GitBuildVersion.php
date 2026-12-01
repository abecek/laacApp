<?php

declare(strict_types=1);

namespace App\Infrastructure\Release;

use LogicException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

final class GitBuildVersion
{
    /** A release is an explicit, stable SemVer tag. */
    private const string RELEASE_PATTERN = 'v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)';

    public function forCheckout(string $path): ?string
    {
        if (! file_exists($path.'/.git')) {
            return null;
        }

        $head = $this->git($path, ['rev-parse', '--short=10', 'HEAD']);
        if ($head === null || ! preg_match('/^[a-f0-9]{10,64}$/D', $head)) {
            return null;
        }

        $release = $this->nearestRelease($path);
        if ($release !== null && $release['distance'] === 0) {
            return $release['tag'];
        }

        $base = $release['next_patch'] ?? LaacVersion::FIRST_RELEASE;
        $branch = $this->git($path, ['symbolic-ref', '--quiet', '--short', 'HEAD']);
        $number = $this->buildNumber($path, $branch, $release['distance'] ?? null);

        return 'v'.$base.'-dev'.$number.'+g'.$head;
    }

    /** @return array{tag: string, next_patch: string, distance: int}|null */
    private function nearestRelease(string $path): ?array
    {
        $tags = $this->git($path, ['tag', '--list', 'v*.*.*']);
        $matches = [];
        foreach (explode("\n", $tags ?? '') as $tag) {
            if (preg_match('/^'.self::RELEASE_PATTERN.'$/D', $tag)) {
                $matches[] = '--match='.$tag;
            }
        }

        if ($matches === []) {
            return null;
        }

        $description = $this->git($path, ['describe', '--tags', '--first-parent', '--long', ...$matches, 'HEAD']);
        if ($description === null || ! preg_match('/^('.self::RELEASE_PATTERN.')-([0-9]+)-g[a-f0-9]+$/D', $description, $parts)) {
            return null;
        }

        return [
            'tag' => $parts[1],
            'next_patch' => $parts[2].'.'.$parts[3].'.'.((int) $parts[4] + 1),
            'distance' => (int) $parts[5],
        ];
    }

    /** Add a commit count on the integration branches when a complete history is available. */
    private function buildNumber(string $path, ?string $branch, ?int $distance): string
    {
        if (! in_array($branch, ['main', 'develop'], true)) {
            return '';
        }

        if ($this->git($path, ['rev-parse', '--is-shallow-repository']) !== 'false') {
            return '';
        }

        $count = $distance === null
            ? $this->git($path, ['rev-list', '--first-parent', '--count', 'HEAD'])
            : (string) $distance;

        return $count !== null && ctype_digit($count) ? '.'.$count : '';
    }

    /** @param list<string> $arguments */
    private function git(string $path, array $arguments): ?string
    {
        try {
            $process = new Process(['git', ...$arguments], $path, timeout: 2);
            $process->run();

            return $process->isSuccessful() ? trim($process->getOutput()) : null;
        } catch (ExceptionInterface|LogicException) {
            return null;
        }
    }
}
