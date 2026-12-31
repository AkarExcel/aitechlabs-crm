<?php

/**
 * End-to-end checks for the Muse Connector API, for a LOCAL copy of the CRM only.
 *
 * php tests/run.php --url=http://localhost:8090 --db=name [--host=localhost] [--user=root] [--pass=] [--prefix=tbl]
 *
 * Adds a temporary client and temporary tokens to the database, and removes them when it finishes.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

$opt = getopt('', ['url:', 'db:', 'host:', 'user:', 'pass:', 'prefix:']);
if (empty($opt['url']) || empty($opt['db'])) {
    fwrite(STDERR, "Usage: php run.php --url=http://localhost:8090 --db=name [--host=] [--user=] [--pass=] [--prefix=tbl]\n");
    exit(2);
}
if (!in_array(parse_url($opt['url'], PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "Refusing to run: these tests write to the database, so only a localhost address is allowed.\n");
    exit(2);
}
$api = rtrim($opt['url'], '/') . '/muse_connector/api/v1';
$p   = $opt['prefix'] ?? 'tbl';
$db  = new PDO('mysql:host=' . ($opt['host'] ?? 'localhost') . ';dbname=' . $opt['db'] . ';charset=utf8mb4', $opt['user'] ?? 'root', $opt['pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$passed = 0;
$failed = 0;

function check($name, $ok, $detail = '')
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  ok    ' : '  FAIL  ') . $name . ($ok || $detail === '' ? '' : '  -> ' . $detail) . "\n";
}

function call($method, $path, $token = null, $body = null, array $headers = [])
{
    global $api;
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $ch = curl_init($api . $path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body));
    }
    $raw    = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $size   = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $text = substr($raw, $size);

    return ['status' => $status, 'headers' => substr($raw, 0, $size), 'json' => json_decode($text, true), 'text' => $text];
}

function run($sql, array $args = [])
{
    global $db;
    $st = $db->prepare($sql);
    $st->execute($args);

    return $st;
}

function ids(array $response)
{
    return array_column($response['json']['data'] ?? [], 'id');
}

/** Every page of a list, so a check does not depend on how many clients there are. */
function all_ids($path, $token)
{
    $ids  = [];
    $page = 1;
    do {
        $r   = call('GET', $path . (strpos($path, '?') === false ? '?' : '&') . "per_page=500&page=$page", $token);
        $ids = array_merge($ids, ids($r));
    } while ($page++ < ($r['json']['meta']['total_pages'] ?? 0));

    return $ids;
}

$admin = run("SELECT staffid FROM {$p}staff WHERE admin = 1 AND active = 1 ORDER BY staffid LIMIT 1")->fetchColumn();
$marker = 'MuseTest' . bin2hex(random_bytes(4));
$tokens = [];
$client = null;

$make = function ($name, $scopes) use (&$tokens, $p, $admin, $db) {
    $token = 'muse_' . bin2hex(random_bytes(32));
    run("INSERT INTO {$p}muse_api_tokens (name, token_hash, scopes, staff_id, created_at) VALUES (?, ?, ?, ?, NOW())", [$name, hash('sha256', $token), $scopes, $admin]);
    $tokens[] = (int) $db->lastInsertId();

    return $token;
};

$made = ['clients' => [], 'tasks' => [], 'leads' => []];
$groups_before = run("SELECT value FROM {$p}options WHERE name = 'muse_connector_groups'")->fetchColumn();

$cleanup = function () use (&$tokens, &$client, &$made, $p, $groups_before) {
    run("UPDATE {$p}options SET value = ? WHERE name = 'muse_connector_groups'", [$groups_before]);
    foreach ($made['tasks'] as $id) {
        foreach (['task_assigned' => 'taskid', 'task_followers' => 'taskid', 'task_comments' => 'taskid', 'task_control_meta' => 'task_id', 'task_control_log' => 'task_id', 'tasks' => 'id'] as $table => $column) {
            if (run("SHOW TABLES LIKE '{$p}$table'")->fetchColumn()) {
                run("DELETE FROM {$p}$table WHERE $column = ?", [$id]);
            }
        }
    }
    foreach ($made['leads'] as $id) {
        run("DELETE FROM {$p}notes WHERE rel_type = 'lead' AND rel_id = ?", [$id]);
        run("DELETE FROM {$p}lead_activity_log WHERE leadid = ?", [$id]);
        run("DELETE FROM {$p}leads WHERE id = ?", [$id]);
    }
    foreach ($made['clients'] as $id) {
        run("DELETE FROM {$p}contact_permissions WHERE userid IN (SELECT id FROM {$p}contacts WHERE userid = ?)", [$id]);
        foreach (['muse_client_meta' => 'client_id', 'contacts' => 'userid', 'clients' => 'userid'] as $table => $column) {
            run("DELETE FROM {$p}$table WHERE $column = ?", [$id]);
        }
    }
    if ($client) {
        run("DELETE FROM {$p}customfieldsvalues WHERE fieldto = 'contacts' AND relid IN (SELECT id FROM {$p}contacts WHERE userid = ?)", [$client]);
        run("DELETE FROM {$p}notes WHERE rel_type = 'customer' AND rel_id = ?", [$client]);
        foreach (['muse_client_activity' => 'client_id', 'muse_client_meta' => 'client_id', 'contacts' => 'userid', 'clients' => 'userid'] as $table => $column) {
            run("DELETE FROM {$p}$table WHERE $column = ?", [$client]);
        }
    }
    foreach ($tokens as $id) {
        foreach (['muse_api_audit_logs' => 'token_id', 'muse_rate_limits' => 'token_id', 'muse_api_tokens' => 'id'] as $table => $column) {
            run("DELETE FROM {$p}$table WHERE $column = ?", [$id]);
        }
    }
};
register_shutdown_function($cleanup);

run("INSERT INTO {$p}clients (company, phonenumber, datecreated, active) VALUES (?, '08000000000', NOW(), 1)", ["$marker Ltd"]);
$client = (int) $db->lastInsertId();
run("INSERT INTO {$p}contacts (userid, is_primary, firstname, lastname, email, phonenumber, datecreated, active) VALUES (?, 1, ?, 'Person', ?, '08011111111', NOW(), 1)", [$client, $marker, strtolower($marker) . '@example.com']);
$contact  = (int) $db->lastInsertId();
$dobField = run("SELECT id FROM {$p}customfields WHERE fieldto = 'contacts' AND active = 1 AND (name LIKE '%birth%' OR name = 'DOB') ORDER BY id LIMIT 1")->fetchColumn();
if ($dobField) {
    run("INSERT INTO {$p}customfieldsvalues (relid, fieldid, fieldto, value) VALUES (?, ?, 'contacts', ?)", [$contact, $dobField, (new DateTime('+3 days'))->modify('-32 years')->format('Y-m-d')]);
}

$all   = $make('test-all', 'clients:read,clients:write-activity');
$read  = $make('test-read', 'clients:read');
$other = $make('test-finance', 'finance:read');
$money = $make('test-money', 'clients:read,finance:read');

echo "Health and authentication\n";
$r = call('GET', '/health');
check('health answers without a token', $r['status'] === 200 && ($r['json']['status'] ?? '') === 'ok' && ($r['json']['version'] ?? '') === '1.0', $r['status'] . ' ' . substr($r['text'], 0, 200));
check('health shows only status, app and version', array_keys($r['json'] ?? []) === ['status', 'app', 'version']);
check('no cookie is needed or relied on', stripos($r['headers'], 'Content-Type: application/json') !== false);
check('401 without a token', call('GET', '/clients')['status'] === 401);
check('401 with a wrong token', call('GET', '/clients', 'muse_' . str_repeat('0', 64))['status'] === 401);
check('401 on a write without a token', call('POST', "/clients/$client/activity", null, ['type' => 'call', 'summary' => 'x'])['status'] === 401);
check('X-Muse-Token also accepted', call('GET', '/clients?per_page=1', null, null, ['X-Muse-Token: ' . $read])['status'] === 200);
check('plain HTTP through a proxy is refused', call('GET', '/health', null, null, ['X-Forwarded-For: 203.0.113.9'])['status'] === 403);
check('only the hash of a token is stored', (int) run("SELECT COUNT(*) FROM {$p}muse_api_tokens WHERE token_hash = ?", [$all])->fetchColumn() === 0);
check('404 as JSON for an unknown endpoint', ($x = call('GET', '/nothing', $read))['status'] === 404 && isset($x['json']['error']));
check('there is no delete endpoint', in_array(call('DELETE', "/clients/$client", $all)['status'], [403, 404, 405], true));

echo "Scopes\n";
check('a token without clients:read cannot list clients', call('GET', '/clients', $other)['status'] === 403);
check('nor read one', call('GET', "/clients/$client", $other)['status'] === 403);
$before = (int) run("SELECT COUNT(*) FROM {$p}muse_client_activity WHERE client_id = ?", [$client])->fetchColumn();
$r      = call('POST', "/clients/$client/activity", $read, ['type' => 'call', 'summary' => 'should not be saved']);
check('a read-only token cannot log activity', $r['status'] === 403 && ($r['json']['error']['code'] ?? '') === 'missing_scope', (string) $r['status']);
check('and nothing was saved', (int) run("SELECT COUNT(*) FROM {$p}muse_client_activity WHERE client_id = ?", [$client])->fetchColumn() === $before);

echo "Client list and profile\n";
$r = call('GET', '/clients?search=' . $marker, $read);
$c = $r['json']['data'][0] ?? [];
check('search finds the client', ids($r) === [$client], $r['status'] . ' ' . substr($r['text'], 0, 300));
check('list has exactly the agreed fields', array_keys($c) === ['id', 'name', 'phone', 'whatsapp', 'email', 'company_or_type', 'status', 'date_of_birth', 'created_at', 'last_contacted_at', 'tags'], implode(',', array_keys($c)));
check('name and phone come from the primary contact', ($c['name'] ?? '') === "$marker Person" && ($c['phone'] ?? '') === '08011111111');
check('never contacted is null', array_key_exists('last_contacted_at', $c) && $c['last_contacted_at'] === null);
$r = call('GET', '/clients?per_page=2&page=1', $read);
check('paging works', count($r['json']['data'] ?? []) <= 2 && ($r['json']['meta']['per_page'] ?? 0) === 2 && ($r['json']['meta']['total'] ?? 0) >= 1);
check('per_page over 500 is rejected', call('GET', '/clients?per_page=501', $read)['status'] === 422);
check('a bad status is rejected', call('GET', '/clients?status=banana', $read)['status'] === 422);
check('a bad updated_since is rejected', call('GET', '/clients?updated_since=yesterday', $read)['status'] === 422);
check('updated_since includes a new client', ids(call('GET', '/clients?search=' . $marker . '&updated_since=' . date('Y-m-d'), $read)) === [$client]);
check('updated_since in the future excludes it', ids(call('GET', '/clients?search=' . $marker . '&updated_since=2099-01-01', $read)) === []);
check('a quote or percent in a search is harmless', call('GET', '/clients?search=' . urlencode("' OR 1=1 -- %_"), $read)['json']['meta']['total'] === 0);
$r = call('GET', "/clients/$client", $read);
check('profile has address, contacts, notes summary and related', isset($r['json']['data']['address'], $r['json']['data']['contacts'], $r['json']['data']['notes_summary']) && array_key_exists('related', $r['json']['data'] ?? []), substr($r['text'], 0, 300));
check('profile never carries a password', stripos($r['text'], 'password') === false);
check('no invoices without finance:read', !isset($r['json']['data']['related']['invoices']));
check('invoices appear with finance:read', array_key_exists('invoices', call('GET', "/clients/$client", $money)['json']['data']['related'] ?? []));
check('404 for a client that does not exist', call('GET', '/clients/999999999', $read)['status'] === 404);

echo "Due for contact and logging\n";
check('a never-contacted client is due', in_array($client, all_ids('/clients/due-for-contact?days=30', $read), true));
$r = call('POST', "/clients/$client/activity", $all, ['type' => 'fax', 'summary' => '', 'next_follow_up_at' => 'soon', 'extra' => 1]);
check('invalid input gives 422 naming each field', $r['status'] === 422 && count(array_intersect(array_keys($r['json']['error']['fields'] ?? []), ['type', 'summary', 'next_follow_up_at', 'extra'])) === 4, $r['text']);
check('a body that is not JSON gives 422', call('POST', "/clients/$client/activity", $all, 'type=call')['status'] === 422);
check('404 when logging against no such client', call('POST', '/clients/999999999/activity', $all, ['type' => 'call', 'summary' => 'x'])['status'] === 404);
$next = date('Y-m-d', strtotime('+4 days'));
$r    = call('POST', "/clients/$client/activity", $all, ['type' => 'call', 'summary' => 'Test <b>call</b> & "quote"', 'outcome' => 'reached', 'next_follow_up_at' => $next]);
check('logging a call gives 201', $r['status'] === 201, $r['status'] . ' ' . substr($r['text'], 0, 300));
check('and sets last_contacted_at', !empty($r['json']['data']['client']['last_contacted_at']) && strpos((string) ($r['json']['data']['client']['next_follow_up_at'] ?? ''), $next) === 0);
$r = call('GET', "/clients/$client/activity", $read);
check('activity lists it once, as sent', ($r['json']['meta']['total'] ?? 0) === 1 && ($r['json']['data'][0]['summary'] ?? '') === 'Test <b>call</b> & "quote"', $r['text']);
$note = (string) run("SELECT description FROM {$p}notes WHERE rel_type = 'customer' AND rel_id = ?", [$client])->fetchColumn();
check('a copy is on the Notes tab, with any HTML made harmless', strpos($note, 'Test &lt;b&gt;call') !== false && strpos($note, '<b>') === false, $note);
check('the client is no longer due', !in_array($client, all_ids('/clients/due-for-contact?days=30', $read), true));
run("UPDATE {$p}muse_client_meta SET last_contacted_at = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE client_id = ?", [$client]);
run("UPDATE {$p}notes SET date_contacted = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE rel_type = 'customer' AND rel_id = ?", [$client]);
check('due again when the last contact is 40 days old', in_array($client, all_ids('/clients/due-for-contact?days=30', $read), true));
check('but not when the limit is 60 days', !in_array($client, all_ids('/clients/due-for-contact?days=60', $read), true));
run("INSERT INTO {$p}notes (rel_type, rel_id, description, date_contacted, addedfrom, dateadded) VALUES ('customer', ?, 'Called by staff<br />\nin the CRM', NOW(), ?, NOW())", [$client, $admin]);
check('a contact recorded by staff counts too', !in_array($client, all_ids('/clients/due-for-contact?days=30', $read), true));
$r = call('GET', "/clients/$client/activity", $read);
check('and shows as plain text from the CRM', ($r['json']['data'][0]['source'] ?? '') === 'crm' && ($r['json']['data'][0]['summary'] ?? '') === "Called by staff\nin the CRM", $r['text']);
$due = call('GET', '/clients/due-for-contact?days=30&per_page=500', $read)['json']['data'] ?? [];
$sorted = array_map(function ($row) { return (string) $row['last_contacted_at']; }, $due);
$copy = $sorted;
sort($copy);
check('due list is never-contacted first, then oldest', $sorted === $copy);

echo "Birthdays\n";
$r = call('GET', '/clients/birthdays?within_days=14&per_page=500', $read);
if ($dobField) {
    check('a birthday in 3 days is listed', in_array($client, ids($r), true), substr($r['text'], 0, 300));
    check('but not within 1 day', !in_array($client, ids(call('GET', '/clients/birthdays?within_days=1&per_page=500', $read)), true));
    $days = array_column($r['json']['data'] ?? [], 'days_until');
    $copy = $days;
    sort($copy);
    check('soonest first', $days === $copy);
} else {
    check('501 when there is no date of birth field', $r['status'] === 501);
}

echo "Follow-ups\n";
run("UPDATE {$p}muse_client_meta SET next_follow_up_at = CURDATE() WHERE client_id = ?", [$client]);
$r = call('GET', '/clients/follow-ups?per_page=500', $read);
$row = current(array_filter($r['json']['data'] ?? [], function ($x) use ($client) { return $x['id'] === $client; }));
check('a follow-up due today is listed with what it is about', $row && $row['overdue'] === false && ($row['about']['outcome'] ?? '') === 'reached', substr($r['text'], 0, 300));
run("UPDATE {$p}muse_client_meta SET next_follow_up_at = DATE_SUB(CURDATE(), INTERVAL 2 DAY) WHERE client_id = ?", [$client]);
$row = current(array_filter(call('GET', '/clients/follow-ups?per_page=500', $read)['json']['data'] ?? [], function ($x) use ($client) { return $x['id'] === $client; }));
check('a missed one stays and is marked overdue', $row && $row['overdue'] === true);
run("UPDATE {$p}muse_client_meta SET next_follow_up_at = DATE_ADD(CURDATE(), INTERVAL 5 DAY) WHERE client_id = ?", [$client]);
check('a later one is not due yet', !in_array($client, ids(call('GET', '/clients/follow-ups?per_page=500', $read)), true));
check('but shows when looking 7 days ahead', in_array($client, ids(call('GET', '/clients/follow-ups?within_days=7&per_page=500', $read)), true));
call('POST', "/clients/$client/activity", $all, ['type' => 'call', 'summary' => 'Done']);
check('logging the next contact clears it', !in_array($client, ids(call('GET', '/clients/follow-ups?within_days=30&per_page=500', $read)), true));

$biz   = $make('test-business', 'business:read');
$bizf  = $make('test-business-money', 'business:read,finance:read');
$write = $make('test-write', 'business:read,business:write,clients:read');

echo "Business views\n";
foreach (['/summary', '/tasks', '/leads', '/staff', '/properties', '/sales', '/projects', '/subscriptions', '/courses', '/enrolments', '/approvals/pending'] as $path) {
    $r = call('GET', $path, $biz);
    check("$path answers", $r['status'] === 200 && array_key_exists('data', $r['json'] ?? []), $r['status'] . ' ' . substr($r['text'], 0, 300));
    check("$path needs business:read", call('GET', $path, $read)['status'] === 403);
}
$s = call('GET', '/summary', $biz)['json']['data'] ?? [];
check('summary counts match the database', ($s['clients']['total'] ?? -1) === (int) run("SELECT COUNT(*) FROM {$p}clients")->fetchColumn()
    && ($s['tasks']['total_open'] ?? -1) === (int) run("SELECT COUNT(*) FROM {$p}tasks WHERE status <> 5")->fetchColumn());
$r = call('GET', '/tasks?overdue=1&per_page=500', $biz);
check('overdue tasks match the database', ($r['json']['meta']['total'] ?? -1) === (int) run("SELECT COUNT(*) FROM {$p}tasks WHERE status IN (1,2,3,4) AND duedate < CURDATE()")->fetchColumn());
check('task fields', !array_diff(['id', 'title', 'status', 'assignee', 'due_at', 'created_at', 'related_client_id'], array_keys(call('GET', '/tasks?per_page=1', $biz)['json']['data'][0] ?? [])));
check('a bad task status is rejected', call('GET', '/tasks?status=banana', $biz)['status'] === 422);
$r = call('GET', '/leads?per_page=1', $biz);
check('lead fields', !array_diff(['id', 'name', 'phone', 'email', 'interest', 'status', 'source', 'created_at', 'last_activity_at'], array_keys($r['json']['data'][0] ?? [])), substr($r['text'], 0, 300));
check('lead total matches the database', ($r['json']['meta']['total'] ?? -1) === (int) run("SELECT COUNT(*) FROM {$p}leads")->fetchColumn());
check('staff directory has nothing but the five fields', array_keys(call('GET', '/staff', $biz)['json']['data'][0] ?? []) === ['id', 'name', 'role', 'email', 'phone']);
$plain = call('GET', '/sales?per_page=500', $biz)['json']['data'][0] ?? [];
$rich  = call('GET', '/sales?per_page=500', $bizf)['json']['data'][0] ?? [];
check('sales amounts are hidden without finance:read', $plain && !isset($plain['amount']) && !isset($plain['balance']));
check('and shown with it', isset($rich['amount']) && array_key_exists('paid', $rich) && array_key_exists('next_payment_due', $rich));
check('approvals have no amounts without finance:read', strpos(call('GET', '/approvals/pending?per_page=500', $biz)['text'], '"amount"') === false);
$r = call('GET', '/approvals/pending', $biz);
check('every approval source could be read', empty($r['json']['meta']['could_not_read']), substr($r['text'], 0, 300));

echo "Finance\n";
foreach (['/finance/fund-requests', '/finance/payments', '/finance/invoices', '/finance/payroll'] as $path) {
    $r = call('GET', $path, $bizf);
    check("$path answers with finance:read", $r['status'] === 200 && array_key_exists('data', $r['json'] ?? []), $r['status'] . ' ' . substr($r['text'], 0, 300));
    check("$path is blocked without it", call('GET', $path, $biz)['status'] === 403);
    check("$path shows no bank details", !preg_match('/account_number|bank_name|account_name/', $r['text']));
}
$r = call('GET', '/finance/payments?per_page=1', $bizf);
check('payment total matches the database', ($r['json']['meta']['total'] ?? -1) === (int) run("SELECT COUNT(*) FROM {$p}invoicepaymentrecords p JOIN {$p}invoices i ON i.id = p.invoiceid")->fetchColumn());
check('payments filter by date and status', call('GET', '/finance/payments?since=2099-01-01&status=paid', $bizf)['json']['meta']['total'] === 0);

echo "Changes (writes)\n";
run("UPDATE {$p}options SET value = 'clients,business,finance' WHERE name = 'muse_connector_groups'");
$r = call('POST', '/clients', $write, ['name' => "$marker New", 'phone' => '+234 809 555 0142']);
check('writes are refused while switched off', $r['status'] === 404, $r['status'] . ' ' . $r['text']);
run("UPDATE {$p}options SET value = 'clients,business,finance,writes' WHERE name = 'muse_connector_groups'");
check('a token without business:write cannot add a client', call('POST', '/clients', $all, ['name' => "$marker New", 'phone' => '08095550142'])['status'] === 403);
check('nor create a task', call('POST', '/tasks', $biz, ['title' => 'x'])['status'] === 403);

$mails = (int) run("SELECT COUNT(*) FROM {$p}mail_queue")->fetchColumn();
$r     = call('POST', '/clients', $write, ['name' => "$marker New", 'phone' => '+234 809 555 0142', 'city' => 'Test City']);
$new   = $r['json']['data']['id'] ?? 0;
if ($new) {
    $made['clients'][] = $new;
}
check('adding a client gives 201', $r['status'] === 201 && ($r['json']['data']['name'] ?? '') === "$marker New", $r['status'] . ' ' . substr($r['text'], 0, 300));
check('no cookie comes back from a write', stripos($r['headers'], 'Set-Cookie') === false, $r['headers']);
$who = run("SELECT c.addedfrom, p.password, p.is_primary FROM {$p}clients c JOIN {$p}contacts p ON p.userid = c.userid WHERE c.userid = ?", [$new])->fetch(PDO::FETCH_ASSOC);
check('it is recorded as added by the token issuer, with no portal password', $who && (int) $who['addedfrom'] === (int) $admin && empty($who['password']) && (int) $who['is_primary'] === 1);
$r = call('POST', '/clients', $write, ['name' => 'Somebody Else', 'phone' => '08095550142']);
check('the same phone written another way gives 409 with the client', $r['status'] === 409 && ($r['json']['existing'][0]['id'] ?? 0) === $new, $r['status'] . ' ' . $r['text']);
check('the same name gives 409', call('POST', '/clients', $write, ['name' => "$marker New", 'email' => 'other@example.test'])['status'] === 409);
check('a client needs a phone or email', call('POST', '/clients', $write, ['name' => "$marker Two"])['status'] === 422);

$staff = (int) run("SELECT staffid FROM {$p}staff WHERE active = 1 AND staffid <> ? ORDER BY staffid LIMIT 1", [$admin])->fetchColumn();
$r = call('POST', '/tasks', $write, ['title' => "$marker task"]);
check('a task missing the required fields is rejected', $r['status'] === 422 && isset($r['json']['error']['fields']['assignee_ids']), $r['text']);
$r = call('POST', '/tasks', $write, ['title' => "$marker task", 'description' => 'Call <them>', 'assignee_ids' => [$staff], 'due_date' => date('Y-m-d', strtotime('+3 days')), 'priority' => 'high', 'related_client_id' => $client]);
$task = $r['json']['data']['id'] ?? 0;
if ($task) {
    $made['tasks'][] = $task;
}
check('creating a task gives 201', $r['status'] === 201 && ($r['json']['data']['assignee']['id'] ?? 0) === $staff && ($r['json']['data']['related_client_id'] ?? 0) === $client, $r['status'] . ' ' . substr($r['text'], 0, 400));
check('it is created by the token issuer', (int) run("SELECT addedfrom FROM {$p}tasks WHERE id = ?", [$task])->fetchColumn() === (int) $admin);
check('it shows when filtered by assignee and search', in_array($task, ids(call('GET', "/tasks?assignee_id=$staff&search=" . $marker, $biz)), true));
$r = call('PATCH', "/tasks/$task", $write, ['comment' => 'Note from the <assistant>']);
check('adding a comment works', $r['status'] === 200 && strpos((string) run("SELECT content FROM {$p}task_comments WHERE taskid = ?", [$task])->fetchColumn(), '&lt;assistant&gt;') !== false, $r['status'] . ' ' . substr($r['text'], 0, 400));
$r = call('PATCH', "/tasks/$task", $write, ['assignee_ids' => [$admin]]);
check('reassigning is refused', $r['status'] === 422 && strpos($r['text'], 'done in the CRM') !== false, $r['text']);
$r = call('PATCH', "/tasks/$task", $write, ['status' => 'in_progress']);
check('changing status works', ($r['json']['data']['status'] ?? '') === 'in_progress', $r['status'] . ' ' . substr($r['text'], 0, 300));
$r = call('POST', "/tasks/$task", $write, ['status' => 'testing']);
check('POST works where PATCH is blocked', ($r['json']['data']['status'] ?? '') === 'testing', $r['text']);
$r = call('PATCH', "/tasks/$task", $write, ['status' => 'complete']);
check('the creator completing it counts as confirmed', ($r['json']['data']['status'] ?? '') === 'complete', $r['text']);

// a task somebody else created for the token holder: only they can confirm it
run("UPDATE {$p}tasks SET status = 4, datefinished = NULL, addedfrom = ? WHERE id = ?", [$staff, $task]);
run("UPDATE {$p}task_assigned SET staffid = ? WHERE taskid = ?", [$admin, $task]);
run("DELETE FROM {$p}task_control_meta WHERE task_id = ?", [$task]);
$r = call('PATCH', "/tasks/$task", $write, ['status' => 'complete']);
check('finishing work someone else must confirm goes to awaiting confirmation', ($r['json']['data']['status'] ?? '') === 'awaiting_confirmation', $r['status'] . ' ' . substr($r['text'], 0, 300));
$r = call('PATCH', "/tasks/$task", $write, ['status' => 'complete']);
check('the API cannot confirm it', $r['status'] === 403 && ($r['json']['error']['code'] ?? '') === 'human_only', $r['text']);
check('404 for a task that does not exist', call('PATCH', '/tasks/999999999', $write, ['comment' => 'x'])['status'] === 404);

$status = run("SELECT id, name FROM {$p}leads_status WHERE isdefault = 0 ORDER BY statusorder LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
run("INSERT INTO {$p}leads (hash, name, status, source, dateadded, addedfrom, assigned, description, address) VALUES (?, ?, ?, 0, NOW(), ?, 0, '', '')", [bin2hex(random_bytes(16)), "$marker lead", $status[0]['id'], $admin]);
$lead = (int) $db->lastInsertId();
$made['leads'][] = $lead;
$r = call('PATCH', "/leads/$lead", $write, ['status' => $status[1]['name'], 'note' => 'Wants a plot <soon>']);
check('updating a lead status and adding a note', $r['status'] === 200 && ($r['json']['data']['status'] ?? '') === $status[1]['name'], $r['status'] . ' ' . substr($r['text'], 0, 400));
check('the note is saved, with HTML made harmless', strpos((string) run("SELECT description FROM {$p}notes WHERE rel_type = 'lead' AND rel_id = ?", [$lead])->fetchColumn(), '&lt;soon&gt;') !== false);
check('lost can be set', (call('PATCH', "/leads/$lead", $write, ['status' => 'lost'])['json']['data']['status'] ?? '') === 'lost');
check('and undone', (call('PATCH', "/leads/$lead", $write, ['status' => $status[0]['name']])['json']['data']['status'] ?? '') === $status[0]['name']);
$customer = run("SELECT name FROM {$p}leads_status WHERE isdefault = 1")->fetchColumn();
check('converting a lead is left to the CRM', call('PATCH', "/leads/$lead", $write, ['status' => $customer])['status'] === 403);
check('an unknown lead field is rejected', call('PATCH', "/leads/$lead", $write, ['lead_value' => 5])['status'] === 422);
$logged = run("SELECT endpoint, payload, status_code FROM {$p}muse_api_audit_logs WHERE token_name = 'test-write' AND status_code IN (200, 201)")->fetchAll(PDO::FETCH_ASSOC);
check('each change is in the audit log', count($logged) >= 9, (string) count($logged));
foreach (['/summary', '/tasks'] as $path) {
    check("there is no delete on $path", call('DELETE', $path, $write)['status'] === 405);
}

echo "Audit, revoking and rate limit\n";
$rows = run("SELECT method, status_code, payload FROM {$p}muse_api_audit_logs WHERE token_id IN (" . implode(',', $tokens) . ') ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$codes = array_map('intval', array_column($rows, 'status_code'));
check('every write attempt is in the audit log', in_array(201, $codes, true) && in_array(403, $codes, true) && in_array(422, $codes, true), implode(',', $codes));
check('reads are not', !in_array('GET', array_column($rows, 'method'), true));
check('no token appears in the log', strpos(json_encode($rows), $all) === false && strpos(json_encode($rows), $read) === false);
run("UPDATE {$p}muse_api_tokens SET revoked_at = NOW() WHERE token_hash = ?", [hash('sha256', $money)]);
check('a revoked token stops working', call('GET', '/clients', $money)['status'] === 401);
$limited = $make('test-limit', 'clients:read');
// start at the beginning of a minute so the count is not split across two
if ((int) date('s') > 40) {
    sleep(61 - (int) date('s'));
}
$last = null;
for ($i = 1; $i <= 61; $i++) {
    $last = call('GET', '/clients?per_page=1', $limited);
    if ($i === 60) {
        check('the 60th request in a minute is allowed', $last['status'] === 200, (string) $last['status']);
    }
}
check('the 61st gets 429 with Retry-After', $last['status'] === 429 && stripos($last['headers'], 'Retry-After:') !== false, (string) $last['status']);

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
