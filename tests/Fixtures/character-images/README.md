# Character Image Upload Fixtures

These six original fantasy pixel-art images are manual-upload fixtures, not default character assignments.
They were generated with the built-in image-generation tool and deterministically center-cropped/downsampled
with GD. High-resolution originals are not needed by the application and are not committed here.

| File | Dimensions | Intended slot |
| --- | --- | --- |
| `avatar-knight.png` | 64 × 64 | Avatar |
| `avatar-druid.png` | 64 × 64 | Avatar |
| `avatar-mage.png` | 64 × 64 | Avatar |
| `background-forest.png` | 326 × 150 | Background |
| `background-castle.png` | 326 × 150 | Background |
| `background-arcane.png` | 326 × 150 | Background |

Upload them through My Account → character actions → Set Avatar / Set Background. Explicitly Save, open the
public profile, replace/remove the image, and exercise admin preview/removal. These files stay outside `public`.
The automated `CharacterImagesTest` also submits all six through the real image-validation application service.
See [functional checks](../../../docs/character-images.md#functional-checks-and-fixtures).

## Generation prompts

### avatar-knight

Use case: stylized-concept. Asset type: square small RPG character avatar for a dark fantasy web profile.
Primary request: original pixel-art portrait of a helmeted knight, warm gold rim light against charcoal background,
bold readable silhouette, centered face and shoulders, designed to remain clear when reduced to 64 by 64 pixels.
No letters, logos, watermark, frame or UI.

### avatar-druid

Use case: stylized-concept. Asset type: square small RPG character avatar for a dark fantasy web profile.
Primary request: original pixel-art portrait of a female forest druid in a moss green hood, calm face, subtle emerald
glow against charcoal background. Centered face and shoulders, large simple readable shapes designed for reduction
to 64 by 64 pixels. No text, logos, watermark, frame or UI.

### avatar-mage

Use case: stylized-concept. Asset type: square small RPG character avatar for a dark fantasy web profile.
Primary request: original pixel-art portrait of an elderly arcane mage with a deep blue hood and silver beard,
subtle violet lighting on dark charcoal background. Centered face and shoulders, readable at 64 by 64 pixels,
restrained detail. No text, logos, watermark, frame or UI.

### background-forest

Use case: stylized-concept. Asset type: wide fantasy character-header background, final target 326 by 150 pixels.
Primary request: original moody pixel-art misty woodland at dusk, deep green pines, dark earthy foreground and a subtle
warm glow between trees. Wide horizontal composition about 2.17 to 1, no people, quiet low-contrast center suitable
behind white text. No text, logos, watermark, border or UI.

### background-castle

Use case: stylized-concept. Asset type: wide fantasy character-header background, final target 326 by 150 pixels.
Primary request: original moody pixel-art medieval castle silhouette on a rocky ridge at sunset, charcoal stone with
muted amber sky and drifting mist. Wide horizontal composition about 2.17 to 1, no people, dark low-contrast scene
suitable behind white text. No letters, logos, watermark, border or UI.

### background-arcane

Use case: stylized-concept. Asset type: wide fantasy character-header background, final target 326 by 150 pixels.
Primary request: original moody pixel-art ruined arcane chamber with weathered stone arches and faint blue-violet
magical light, dark atmospheric tones. Wide horizontal composition about 2.17 to 1, no readable runes, no people,
subdued details suitable behind white text. No text, logos, watermark, border or UI.
