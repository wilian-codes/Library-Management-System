<?php
// Form fields with a label and an error. $id defaults to the name; give one when the same form is on the page twice (in boxes).

function field(string $name, string $label, string $value = '', ?string $error = null, string $type = 'text', string $autocomplete = 'off', int $max = 100, bool $required = true, ?string $id = null): void
{
    $id ??= $name;
    $describe = $error === null ? '' : ' aria-invalid="true" aria-describedby="' . e("$id-error") . '"';
    ?>
    <label for="<?= e($id) ?>"><?= e($label) ?></label>
    <input id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" maxlength="<?= e($max) ?>" autocomplete="<?= e($autocomplete) ?>"<?= $required ? ' required' : '' ?><?= $describe ?>>
    <?php if ($error !== null): ?>
        <p class="error" id="<?= e("$id-error") ?>"><?= e($error) ?></p>
    <?php endif;
}

function textarea_field(string $name, string $label, string $value = '', int $rows = 3, int $max = 5000, ?string $id = null): void
{
    $id ??= $name;
    ?>
    <label for="<?= e($id) ?>"><?= e($label) ?></label>
    <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= e($rows) ?>" maxlength="<?= e($max) ?>"><?= "\n" . e($value) ?></textarea>
    <?php
}

function check_field(string $name, string $label, bool $checked, ?string $id = null): void
{
    ?>
    <label class="check"><input type="checkbox" id="<?= e($id ?? $name) ?>" name="<?= e($name) ?>" value="1"<?= $checked ? ' checked' : '' ?>> <?= e($label) ?></label>
    <?php
}

/** $options is value => label. */
function select_field(string $name, string $label, array $options, string $value = '', ?string $id = null): void
{
    $id ??= $name;
    ?>
    <label for="<?= e($id) ?>"><?= e($label) ?></label>
    <select id="<?= e($id) ?>" name="<?= e($name) ?>">
        <?php foreach ($options as $optionValue => $optionLabel): ?>
            <option value="<?= e($optionValue) ?>"<?= (string) $optionValue === $value ? ' selected' : '' ?>><?= e($optionLabel) ?></option>
        <?php endforeach; ?>
    </select>
    <?php
}

/** A category's colour as a small dot (classes only: the CSP blocks inline styles). */
function color_dot(?string $color): string
{
    return $color === null ? '<span class="swatch swatch-none" aria-hidden="true"></span>' : '<span class="swatch swatch-' . e(strtolower($color)) . '" aria-hidden="true"></span>';
}

/** The colour choice: one radio button per colour, and "No colour". */
function color_field(string $name, string $label, ?string $value, string $id): void
{
    ?>
    <fieldset class="swatch-picker">
        <legend><?= e($label) ?></legend>
        <label><input type="radio" name="<?= e($name) ?>" id="<?= e($id) ?>" value=""<?= $value === null ? ' checked' : '' ?>><?= color_dot(null) ?>None</label>
        <?php foreach (CATEGORY_COLORS as $color): ?>
            <label><input type="radio" name="<?= e($name) ?>" value="<?= e($color) ?>"<?= $value === $color ? ' checked' : '' ?>><?= color_dot($color) ?><?= e(label_of($color)) ?></label>
        <?php endforeach; ?>
    </fieldset>
    <?php
}

/** Codes as dropdown options: code => readable label. */
function options_of(array $codes): array
{
    return array_combine($codes, array_map('label_of', $codes));
}

/** The message after a change, from ?done=... $thing names what was changed ("Book"), so the note says "Book added." */
function done_message(string $thing = ''): void
{
    $named = $thing === '' ? [] : [
        'created' => "$thing added.", 'saved' => "$thing saved.", 'back' => "$thing restored.",
        'put_away' => "$thing archived. It is on the Archived tab, where it can be restored.",
    ];
    $messages = $named + [
        'copies_added' => 'Copies added. They start on the Just returned shelf, so the next reshelving run puts them in place.',
        'copy_saved' => 'Copy saved.', 'cover' => 'Cover picture saved.', 'cover_off' => 'Cover picture taken off. A cover is drawn again.',
        'waived' => 'Waived. It stopped counting, and the reason is in the audit log.',
        'replaced' => 'Replacement received. Add the new copy on the book page.', 'paid' => 'Payment saved. The receipt was sent.',
        'created' => 'Created.', 'saved' => 'Saved.', 'deleted' => 'Deleted.', 'sent' => 'The link was sent.',
        'renewed' => 'Renewed. The new due date is below.', 'voided' => 'Voided.',
        'requested' => 'Requested. You get a message when it is ready at the desk.', 'cancelled' => 'Cancelled.',
        'listed' => 'Added to your request. Add more books, or send it from My borrowing.', 'unlisted' => 'Taken out of your request.',
        'chosen' => 'Plan chosen. Pay at the desk to start it.',
        'password' => 'Your password was changed. Your other devices are logged out.',
        'archived' => 'Archived. Its email, phone and employee number are free again.',
        'restored' => 'Restored, deactivated. Activate it when they may log in again.',
        'put_away' => 'Archived. It is on the Archived tab, where it can be restored.',
        'back' => 'Restored.',
    ];
    $done = query_text('done');

    if (isset($messages[$done])) {
        echo '<p class="good" role="status">', e($messages[$done]), '</p>';
    }
}
