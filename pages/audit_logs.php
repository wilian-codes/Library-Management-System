<?php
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

/** JSON from the log as readable lines. */
$show = function (?string $json): string {
    $values = $json === null ? null : json_decode($json, true);

    return $values === null || $values === [] ? 'None' : (string) json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};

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
                <p class="muted">Read-only.</p>
            </div>
        </section>
        <form class="filters" method="get">
            <div><?php select_field('action', 'Action', ['' => 'All'] + audit_options('action'), $filter['action']); ?></div>
            <div><?php select_field('module', 'Module', ['' => 'All'] + audit_options('module'), $filter['module']); ?></div>
            <div><?php field('who', 'Who', $filter['who'], required: false); ?></div>
            <div><?php field('record', 'Record', $filter['record'], required: false); ?></div>
            <div><?php field('from', 'From', $filter['from'], type: 'date', required: false); ?></div>
            <div><?php field('to', 'To', $filter['to'], type: 'date', required: false); ?></div>
            <button type="submit">Filter</button>
        </form>
        <section class="card">
            <table class="data-table" data-server>
                <thead><tr><?php sort_header('When', 'when'); sort_header('Who', 'who'); sort_header('Action', 'action'); sort_header('Record', 'record'); ?><th>Details</th></tr></thead>
                <tbody>
                <?php foreach ($list['rows'] as $row): ?>
                    <tr>
                        <td><?= e(format_time($row['created_at'])) ?></td>
                        <td><?= e($row['who'] ?? 'System or unknown') ?></td>
                        <td><?= e(label_of($row['action'])) ?></td>
                        <td><?= e(label_of($row['module'])) ?><?= $row['record_id'] === null ? '' : ' ' . e($row['record_id']) ?></td>
                        <td>
                            <details>
                                <summary>Show</summary>
                                <dl>
                                    <dt>Before</dt><dd><pre><?= e($show($row['old_values'])) ?></pre></dd>
                                    <dt>After</dt><dd><pre><?= e($show($row['new_values'])) ?></pre></dd>
                                    <dt>IP</dt><dd><?= e($row['ip_address'] ?? 'None') ?></dd>
                                    <dt>Browser</dt><dd><?= e($row['user_agent'] ?? 'None') ?></dd>
                                </dl>
                            </details>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$list['rows']): ?>
                    <tr><td colspan="5">Nothing found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <?php pagination($list, $filter); ?>
        </section>
    </main>
</div>
<?php require __DIR__ . '/../components/footer.php'; ?>
