<?php
// Form fields with a label and an error.

function field(string $name, string $label, string $value = '', ?string $error = null, string $type = 'text', string $autocomplete = 'off', int $max = 100, bool $required = true): void
{
    $describe = $error === null ? '' : ' aria-invalid="true" aria-describedby="' . e("$name-error") . '"';
    ?>
    <label for="<?= e($name) ?>"><?= e($label) ?></label>
    <input id="<?= e($name) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" maxlength="<?= e($max) ?>" autocomplete="<?= e($autocomplete) ?>"<?= $required ? ' required' : '' ?><?= $describe ?>>
    <?php if ($error !== null): ?>
        <p class="error" id="<?= e("$name-error") ?>"><?= e($error) ?></p>
    <?php endif;
}

function textarea_field(string $name, string $label, string $value = '', int $rows = 3, int $max = 5000): void
{
    ?>
    <label for="<?= e($name) ?>"><?= e($label) ?></label>
    <textarea id="<?= e($name) ?>" name="<?= e($name) ?>" rows="<?= e($rows) ?>" maxlength="<?= e($max) ?>"><?= "\n" . e($value) ?></textarea>
    <?php
}

function check_field(string $name, string $label, bool $checked): void
{
    ?>
    <label class="check"><input type="checkbox" id="<?= e($name) ?>" name="<?= e($name) ?>" value="1"<?= $checked ? ' checked' : '' ?>> <?= e($label) ?></label>
    <?php
}

/** $options is value => label. */
function select_field(string $name, string $label, array $options, string $value = ''): void
{
    ?>
    <label for="<?= e($name) ?>"><?= e($label) ?></label>
    <select id="<?= e($name) ?>" name="<?= e($name) ?>">
        <?php foreach ($options as $optionValue => $optionLabel): ?>
            <option value="<?= e($optionValue) ?>"<?= (string) $optionValue === $value ? ' selected' : '' ?>><?= e($optionLabel) ?></option>
        <?php endforeach; ?>
    </select>
    <?php
}

/** Codes as dropdown options: code => readable label. */
function options_of(array $codes): array
{
    return array_combine($codes, array_map('label_of', $codes));
}

/** The message after a change, from ?done=... */
function done_message(): void
{
    $messages = [
        'created' => 'Created.', 'saved' => 'Saved.', 'deleted' => 'Deleted.', 'sent' => 'The link was sent.',
        'renewed' => 'Renewed. The new due date is below.', 'voided' => 'Voided.',
        'requested' => 'Requested. You get a message when it is ready at the desk.', 'cancelled' => 'Cancelled.',
        'password' => 'Your password was changed. Your other devices are logged out.',
    ];
    $done = query_text('done');

    if (isset($messages[$done])) {
        echo '<p class="good" role="status">', e($messages[$done]), '</p>';
    }
}
