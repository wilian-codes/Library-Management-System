<?php
// The audit logs, read-only. Each row opens a box with what changed (before and after, field by field) and where it came from.
require __DIR__ . '/../services/bootstrap.php';
require __DIR__ . '/../services/audit_list.php';
require __DIR__ . '/../components/field.php';
require __DIR__ . '/../components/pagination.php';

require_role('ADMIN');

$filter = [
    'action' => query_text('action'), 'module' => query_text('module'), 'who' => query_text('who'), 'record' => query_text('record'),
    'from' => filter_date(query_text('from')), 'to' => filter_date(query_text('to')),
];
$list = list_audit_logs($filter, query_page());
$isFiltered = implode('', $filter) !== '';

// Badge colours: green for things that went through, red for taking away or failing, amber for changes.
const AUDIT_GOOD = ['CREATE', 'LOGIN', 'CHECKOUT', 'RETURN', 'RENEW', 'PAYMENT', 'REQUEST'];
const AUDIT_BAD = ['DELETE', 'LOGIN_FAILED', 'VOID', 'WAIVE', 'MARK_LOST', 'MARK_MISSING', 'WITHDRAW', 'CANCEL', 'EXPIRE'];
const AUDIT_CHANGE = ['UPDATE', 'ID_CHECK'];

$actionColour = fn(string $action): string => in_array($action, AUDIT_GOOD, true) ? 'ok' : (in_array($action, AUDIT_BAD, true) ? 'bad' : (in_array($action, AUDIT_CHANGE, true) ? 'wait' : ''));

/** The JSON of a log as an array (empty when there is none). */
$values = function (?string $json): array {
    $decoded = $json === null ? null : json_decode($json, true);

    return is_array($decoded) ? $decoded : [];
};

/** One saved value as text: lists and objects stay short JSON. */
$text = function (mixed $value): string {
    return match (true) {
        $value === null => 'None',
        is_bool($value) => $value ? 'Yes' : 'No',
        is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        default => (string) $value,
    };
};

/** Field by field: [name, before, after, changed?]. Fields only in one of the two still show, with "None" on the other side. */
$changes = function (array $row) use ($values): array {
    $before = $values($row['old_values']);
    $after = $values($row['new_values']);
    $lines = [];
    foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
        $old = $before[$key] ?? null;
        $new = $after[$key] ?? null;
        $lines[] = [ucfirst(str_replace('_', ' ', (string) $key)), $old, $new, $old !== $new];
    }

    return $lines;
};

$recordText = fn(array $row): string => label_of($row['module']) . ($row['record_id'] === null ? '' : " #{$row['record_id']}");

$title = 'Audit logs';
require __DIR__ . '/../components/header.php';
?>
<div class="layout">
    <?php require __DIR__ . '/../components/sidebar.php'; ?>
    <main class="page">
        <section class="page-head">
            <div>
                <p class="eyebrow">Administration</p>
                <h1>Audit logs</h1>
                <p class="muted">Read-only. Every change, login, payment and desk action, with who did it and what it was before and after.</p>
            </div>
        </section>

        <form class="card filters audit-filters" method="get" role="search">
            <div><?php select_field('action', 'Action', ['' => 'All actions'] + audit_options('action'), $filter['action']); ?></div>
            <div><?php select_field('module', 'Module', ['' => 'All modules'] + audit_options('module'), $filter['module']); ?></div>
            <div><?php field('who', 'Who', $filter['who'], required: false); ?></div>
            <div><?php field('record', 'Record no.', $filter['record'], required: false); ?></div>
            <div><?php field('from', 'From', $filter['from'], type: 'date', required: false); ?></div>
            <div><?php field('to', 'To', $filter['to'], type: 'date', required: false); ?></div>
            <div class="filter-buttons">
                <button type="submit"><?= icon('filter') ?>Filter</button>
                <?php if ($isFiltered): ?><a class="button light" href="<?= e(url('pages/audit_logs.php')) ?>">Clear</a><?php endif; ?>
            </div>
        </form>

        <section class="card">
            <?php if (!$list['rows']): ?>
                <div class="empty"><span class="disc"><?= icon('log') ?></span><p>Nothing found.</p></div>
            <?php else: ?>
                <table class="data-table rows-open audit-table" data-server>
                    <thead><tr><?php sort_header('When', 'when'); sort_header('Who', 'who'); sort_header('Action', 'action'); sort_header('Record', 'record'); ?><th>What changed</th><th><span class="unseen">Details</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <?php $fields = array_column(array_filter($changes($row), fn($line) => $line[3]), 0); ?>
                        <tr>
                            <td data-label="When"><strong><?= e(format_date($row['created_at'])) ?></strong><small class="note"><?= e(date('g:i:s A', strtotime($row['created_at']))) ?></small></td>
                            <td data-label="Who">
                                <?php if ($row['who'] === null): ?>
                                    <span class="person-cell"><span class="avatar system" aria-hidden="true"><?= icon('gear') ?></span><span class="muted">System or unknown</span></span>
                                <?php else: ?>
                                    <span class="person-cell"><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row['who'], 0, 1))) ?></span><span><?= e($row['who']) ?></span></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Action"><span class="badge <?= e($actionColour($row['action'])) ?>"><?= e(label_of($row['action'])) ?></span></td>
                            <td data-label="Record"><?= e($recordText($row)) ?></td>
                            <td data-label="What changed" class="changed-fields"><?= $fields ? e(implode(', ', array_slice($fields, 0, 3)) . (count($fields) > 3 ? ' +' . (count($fields) - 3) . ' more' : '')) : '<span class="muted">Nothing saved</span>' ?></td>
                            <td class="row-end"><button class="small-button" type="button" command="show-modal" commandfor="log_<?= e($row['log_id']) ?>" data-open="log_<?= e($row['log_id']) ?>"><?= icon('go') ?>Details</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <?php pagination($list, $filter); ?>
        </section>

        <?php foreach ($list['rows'] as $row): ?>
            <?php $box = "log_{$row['log_id']}"; $lines = $changes($row); ?>
            <dialog class="sheet wide" id="<?= e($box) ?>" aria-labelledby="<?= e($box) ?>_title">
                <div class="sheet-head">
                    <span class="disc"><?= icon('log') ?></span>
                    <div>
                        <p class="eyebrow">Log no. <?= e($row['log_id']) ?></p>
                        <h2 id="<?= e($box) ?>_title"><?= e(label_of($row['action'])) ?> · <?= e($recordText($row)) ?></h2>
                        <p class="muted"><?= e($row['who'] ?? 'System or unknown') ?> · <?= e(format_date($row['created_at'])) ?>, <?= e(date('g:i:s A', strtotime($row['created_at']))) ?></p>
                    </div>
                    <span class="badge big <?= e($actionColour($row['action'])) ?>"><?= e(label_of($row['action'])) ?></span>
                </div>

                <h3>What changed</h3>
                <?php if (!$lines): ?>
                    <p class="muted-small">Nothing else was saved with this action.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="change-table" data-plain>
                            <thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead>
                            <tbody>
                            <?php foreach ($lines as [$label, $old, $new, $isChanged]): ?>
                                <tr class="<?= $isChanged ? 'is-changed' : '' ?>">
                                    <th scope="row"><?= e($label) ?></th>
                                    <td class="<?= $old === null ? 'muted' : 'old-value' ?>"><?= e($text($old)) ?></td>
                                    <td class="<?= $new === null ? 'muted' : 'new-value' ?>"><?= e($text($new)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <h3>Where it came from</h3>
                <dl class="sheet-details">
                    <dt>Who</dt><dd><?= e($row['who'] ?? 'System or unknown (the nightly job, or someone not logged in)') ?></dd>
                    <dt>IP address</dt><dd><?= e($row['ip_address'] ?? 'None') ?></dd>
                    <dt>Browser</dt><dd class="small-text"><?= e($row['user_agent'] ?? 'None') ?></dd>
                </dl>
                <div class="sheet-foot"><button type="button" command="close" commandfor="<?= e($box) ?>" data-close>Close</button></div>
            </dialog>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
