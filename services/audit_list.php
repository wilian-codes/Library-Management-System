<?php
// Reading the audit logs. There is nothing here that changes them.

function list_audit_logs(array $filter, int $page): array
{
    $where = '1 = 1';
    $params = [];

    if ($filter['action'] !== '') {
        $where .= ' AND a.action = ?';
        $params[] = $filter['action'];
    }
    if ($filter['module'] !== '') {
        $where .= ' AND a.module = ?';
        $params[] = $filter['module'];
    }
    if ($filter['who'] !== '') {
        $where .= " AND u.first_name + ' ' + u.last_name LIKE ? ESCAPE '\\'";
        $params[] = like_text($filter['who']);
    }
    if ($filter['record'] !== '') {
        $where .= ' AND a.record_id = ?';
        $params[] = $filter['record'];
    }
    if ($filter['from'] !== '') {
        $where .= ' AND a.created_at >= CAST(? AS DATE)';
        $params[] = $filter['from'];
    }
    if ($filter['to'] !== '') {
        $where .= ' AND a.created_at < DATEADD(DAY, 1, CAST(? AS DATE))';   // the whole last day
        $params[] = $filter['to'];
    }

    return page_of(
        "a.log_id, a.created_at, a.action, a.module, a.record_id, a.old_values, a.new_values, a.ip_address, a.user_agent,
         u.first_name + ' ' + u.last_name AS who",
        "dbo.libsys_audit_logs AS a LEFT JOIN dbo.libsys_users AS u ON u.user_id = a.user_id WHERE $where",
        sort_order(['when' => 'a.created_at', 'who' => 'u.last_name, u.first_name', 'action' => 'a.action', 'record' => 'a.module, a.record_id'], 'a.created_at DESC, a.log_id DESC', 'a.log_id DESC'),
        $params,
        $page
    );
}

/** Values that exist in the logs, for a dropdown. $column is our own text. */
function audit_options(string $column): array
{
    $values = array_column(rows_of("SELECT DISTINCT $column AS value FROM dbo.libsys_audit_logs ORDER BY value"), 'value');

    return array_combine($values, array_map('label_of', $values));
}
