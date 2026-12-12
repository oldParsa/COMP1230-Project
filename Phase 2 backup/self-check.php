<?php
// self-check.php — COMP1230 Group Project, Phase 2 self-check (version 2026-11-11 02:42).
// Put this file in public_html/comp1230/assignments/project/ and open
//   https://<username>.gblearn.com/comp1230/assignments/project/self-check.php
// It runs the instructor's Phase 2 checklist (brief §5.7) on your copy. Do not edit it.
declare(strict_types=1);

// ───── from gp1-lib.php ─────
// gp1-lib.php — shared code for the COMP1230 Group Project Phase 1 checker and publisher.
// Rubric: COMP1230-Group-Project-Brief §4.8 (checklist 16, code 4, AI declaration −2), §2 late rule.

const GP1_PHASE_MAX = 20;
const GP1_CHECKLIST_MAX = 16;
const GP1_AUD_DEDUCTION = 2;
const GP1_LATE_PER_DAY = 4;          // 20% of the 20-mark phase per day late, §2
const GP1_LATE_MAX_DAYS = 5;

// Checklist items, exactly as §4.8 lists them. Each part is [key, text, marks].
const GP1_CHECKS = [
    1  => ['index.php opens (status 200) and shows no PHP error or warning text', [
        ['1', 'index.php opens with status 200 and no PHP error or warning text', 1]]],
    2  => ['The home page lists the two sample groups, each with its owner\'s display name', [
        ['2a', 'Both sample groups are listed', 1],
        ['2b', 'Each sample group shows its owner\'s display name', 1]]],
    3  => ['team.php shows the team, the section and three members; three Copy links', [
        ['3a', 'Team number, section and three members, each with a full name and a student ID', 1],
        ['3b', 'Three Copy links in the address format of §4.6', 1]]],
    4  => ['login.php shows the two test accounts; logging in as tester1 works', [
        ['4a', 'login.php shows the two test accounts', 1],
        ['4b', 'Logging in as tester1 shows "Logged in as Tester One"', 1]]],
    5  => ['A wrong password shows the right message and does not log in', [
        ['5', 'A wrong password shows "Username or password is incorrect." and does not log in', 1]]],
    6  => ['Registering logs the user in; a taken username shows an error', [
        ['6a', 'Registering a new user logs them in', 1],
        ['6b', 'Registering the same username again shows an error', 1]]],
    7  => ['A group created while logged in appears on the home page', [
        ['7', 'A group created while logged in appears on the home page', 2]]],
    8  => ['After logging out, group-create.php redirects to login.php', [
        ['8', 'After logging out, group-create.php redirects to login.php', 1]]],
    9  => ['Editing a group changes it on the home page', [
        ['9', 'Editing a group changes it on the home page', 1]]],
    10 => ['Deleting a group (POST) removes it from the home page', [
        ['10', 'Deleting a group (POST) removes it from the home page', 1]]],
    11 => ['An empty title and a capacity of 11 are each refused', [
        ['11a', 'An empty title is refused: error message, typed values kept, no group added', 0.5],
        ['11b', 'A capacity of 11 is refused: error message, typed values kept, no group added', 0.5]]],
];

// Code criteria, exactly as §4.8 lists them. The marker decides these; the scan only flags.
const GP1_CODE = [
    'code_sql'    => 'Every query uses a prepared statement, with placeholders for every value. No variable is put inside an SQL string',
    'code_pass'   => 'Passwords use password_hash() and password_verify(); session_regenerate_id(true) runs on login',
    'code_escape' => 'Every value that came from the user or the database is printed with htmlspecialchars()',
    'code_shared' => 'The database details appear only in db.php; the header and footer are shared, not copied into every page',
];

// ───────────────────────────── HTTP: one "browser" with its own cookies ─────────────────────────────

final class Gp1Response
{
    public function __construct(
        public int $status,
        public string $body,
        public string $url,
        public array $chain,      // every [status, url] before the final page
        public ?string $error = null,
    ) {}
}

final class Gp1Browser
{
    private $ch;
    public int $requests = 0;
    public bool $sendHidden = false;   // marker's decision: also send the hidden fields of the form, as a browser does
    private string $lastBody = '';

    public function __construct(private ?string $auth, private int $timeout, private ?string $resolve)
    {
        $this->ch = curl_init();
        curl_setopt_array($this->ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE     => '',            // in-memory cookie engine, kept for this browser only
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT      => 'COMP1230-Phase1-Checker',
            CURLOPT_ENCODING       => '',
        ]);
        if ($resolve !== null) {
            curl_setopt($this->ch, CURLOPT_RESOLVE, [$resolve]);
        }
    }

    public function get(string $url, bool $follow = true): Gp1Response
    {
        return $this->send('GET', $url, null, $follow);
    }

    public function post(string $url, array $fields, bool $follow = true): Gp1Response
    {
        if ($this->sendHidden && $this->lastBody !== '') {
            $fields = $fields + gp1_hidden_fields($this->lastBody, $url);
        }
        return $this->send('POST', $url, $fields, $follow);
    }

    private function send(string $method, string $url, ?array $fields, bool $follow): Gp1Response
    {
        $chain = [];
        $startHost = parse_url($url, PHP_URL_HOST);
        for ($hop = 0; $hop < 10; $hop++) {
            $this->requests++;
            curl_setopt($this->ch, CURLOPT_URL, $url);
            $sameHost = parse_url($url, PHP_URL_HOST) === $startHost;
            curl_setopt($this->ch, CURLOPT_USERPWD, ($this->auth !== null && $sameHost) ? $this->auth : '');
            curl_setopt($this->ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            if ($method === 'POST') {
                curl_setopt($this->ch, CURLOPT_POST, true);
                curl_setopt($this->ch, CURLOPT_POSTFIELDS, http_build_query($fields ?? []));
            } else {
                curl_setopt($this->ch, CURLOPT_HTTPGET, true);
            }
            $raw = curl_exec($this->ch);
            if ($raw === false) {
                return new Gp1Response(0, '', $url, $chain, curl_error($this->ch));
            }
            $hsize = curl_getinfo($this->ch, CURLINFO_HEADER_SIZE);
            $status = (int) curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE);
            $head = substr($raw, 0, $hsize);
            $body = substr($raw, $hsize);
            $location = null;
            if (preg_match_all('/^Location:\s*(.+)$/im', $head, $m)) {
                $location = trim(end($m[1]));
            }
            if ($follow && $status >= 300 && $status < 400 && $location !== null) {
                $chain[] = [$status, $url, $location];
                $url = gp1_resolve_url($url, $location);
                if (!in_array($status, [307, 308], true)) {
                    $method = 'GET';
                    $fields = null;
                }
                continue;
            }
            $resp = new Gp1Response($status, $body, $url, $chain);
            $this->lastBody = $body;
            if (!$follow && $location !== null) {
                $resp->chain[] = [$status, $url, $location];
            }
            return $resp;
        }
        return new Gp1Response(0, '', $url, $chain, 'too many redirects');
    }
}

function gp1_resolve_url(string $base, string $rel): string
{
    if (preg_match('#^https?://#i', $rel)) {
        return $rel;
    }
    $p = parse_url($base);
    $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    if (str_starts_with($rel, '//')) {
        return $p['scheme'] . ':' . $rel;
    }
    if (str_starts_with($rel, '/')) {
        $path = $rel;
    } else {
        $dir = preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/');
        $path = $dir . $rel;
    }
    // Remove ./ and ../ segments.
    $q = '';
    if (($pos = strpos($path, '?')) !== false) {
        $q = substr($path, $pos);
        $path = substr($path, 0, $pos);
    }
    $out = [];
    foreach (explode('/', $path) as $seg) {
        if ($seg === '..') {
            array_pop($out);
        } elseif ($seg !== '.') {
            $out[] = $seg;
        }
    }
    return $origin . implode('/', $out) . $q;
}

// ───────────────────────────── HTML helpers ─────────────────────────────

function gp1_xpath(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . ($html === '' ? '<html></html>' : $html), LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    return new DOMXPath($doc);
}

function gp1_norm(string $s): string
{
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

// The visible text of a page, one space between words.
function gp1_text(string $html): string
{
    $x = gp1_xpath($html);
    foreach (iterator_to_array($x->query('//script|//style')) as $n) {
        $n->parentNode->removeChild($n);
    }
    $body = $x->query('//body')->item(0) ?? $x->document->documentElement;
    return gp1_norm($body?->textContent ?? '');
}

function gp1_has_php_error(string $html): ?string
{
    $t = gp1_norm(strip_tags($html));
    if (preg_match('/\b(Fatal error|Parse error|Warning|Notice|Deprecated)\s*:.{0,400}?\bon line\s+\d+/is', $t, $m)) {
        return mb_substr($m[0], 0, 160);
    }
    if (preg_match('/\b(Uncaught\s+\w*Exception|Stack trace:)/', $t, $m)) {
        return $m[0];
    }
    return null;
}

function gp1_logged_in_as(string $html): ?string
{
    if (preg_match('/Logged in as\s+(.{1,60}?)(?:\s+Log out|\s+New group|$)/u', gp1_text($html), $m)) {
        return trim($m[1]);
    }
    return null;
}

function gp1_shows_logged_in_as(string $html, string $name): bool
{
    return str_contains(gp1_text($html), 'Logged in as ' . $name);
}

// Text of every element whose class list includes the word "error".
function gp1_error_texts(string $html): array
{
    $x = gp1_xpath($html);
    $out = [];
    foreach ($x->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' error ')]") as $n) {
        $t = gp1_norm($n->textContent);
        if ($t !== '') {
            $out[] = $t;
        }
    }
    return $out;
}

// The smallest table row (or, failing that, block) on the page that contains $needle.
function gp1_row_text(string $html, string $needle): ?string
{
    $x = gp1_xpath($html);
    $lit = gp1_xpath_literal($needle);
    $rows = $x->query("//tr[contains(normalize-space(.), $lit)]");
    if ($rows->length > 0) {
        return gp1_norm($rows->item($rows->length - 1)->textContent);
    }
    foreach (['li', 'article', 'section', 'div', 'p'] as $tag) {
        $rows = $x->query("//{$tag}[contains(normalize-space(.), $lit)]");
        if ($rows->length > 0) {
            return gp1_norm($rows->item($rows->length - 1)->textContent);
        }
    }
    return null;
}

// The Edit link's id in the row that contains $title, from href="group-edit.php?id=N".
function gp1_edit_id(string $html, string $title): ?int
{
    $x = gp1_xpath($html);
    $lit = gp1_xpath_literal($title);
    foreach (['tr', 'li', 'article', 'div'] as $tag) {
        $rows = $x->query("//{$tag}[contains(normalize-space(.), $lit)]");
        for ($i = $rows->length - 1; $i >= 0; $i--) {
            foreach ($x->query('.//a[@href]', $rows->item($i)) as $a) {
                if (preg_match('/(?:^|\/)group-edit\.php\?id=(\d+)$/', trim($a->getAttribute('href')), $m)) {
                    return (int) $m[1];
                }
            }
        }
    }
    return null;
}

function gp1_xpath_literal(string $s): string
{
    if (!str_contains($s, "'")) {
        return "'$s'";
    }
    if (!str_contains($s, '"')) {
        return "\"$s\"";
    }
    return "concat('" . str_replace("'", "', \"'\", '", $s) . "')";
}

// Hidden inputs of the form on $html that posts to $target (by file name); any form if none matches.
function gp1_hidden_fields(string $html, string $target): array
{
    $x = gp1_xpath($html);
    $want = basename((string) parse_url($target, PHP_URL_PATH));
    $forms = iterator_to_array($x->query('//form'));
    $pick = [];
    foreach ($forms as $f) {
        $action = basename((string) parse_url(trim($f->getAttribute('action')), PHP_URL_PATH));
        if ($action === $want || ($action === '' && $want !== '')) {
            $pick[] = $f;
        }
    }
    $out = [];
    foreach ($pick ?: $forms as $f) {
        foreach ($x->query('.//input[@type="hidden"][@name]', $f) as $in) {
            $out[$in->getAttribute('name')] ??= $in->getAttribute('value');
        }
        if ($pick !== []) {
            break;
        }
    }
    unset($out['id']);   // the checker always sends its own id
    return $out;
}

// Current values of the named form fields on a page (input value or textarea text).
function gp1_field_values(string $html, array $names): array
{
    $x = gp1_xpath($html);
    $out = [];
    foreach ($names as $name) {
        $lit = gp1_xpath_literal($name);
        $n = $x->query("//textarea[@name=$lit]")->item(0);
        if ($n !== null) {
            $out[$name] = $n->textContent;
            continue;
        }
        $n = $x->query("//input[@name=$lit]")->item(0);
        $out[$name] = $n?->getAttribute('value');
        $sel = $x->query("//select[@name=$lit]//option[@selected]")->item(0);
        if ($n === null && $sel !== null) {
            $out[$name] = $sel->getAttribute('value') ?: $sel->textContent;
        }
    }
    return $out;
}

// ───────────────────────────── roster, dates, late rule ─────────────────────────────

function gp1_username_from_id(string $studentId, string $termPrefix): string
{
    return strtolower($termPrefix) . substr(preg_replace('/\D/', '', $studentId), -6);
}

function gp1_read_csv(string $path): array
{
    $fh = fopen($path, 'r');
    if ($fh === false) {
        throw new RuntimeException("Cannot open $path");
    }
    $bom = fread($fh, 3);
    if ($bom !== "\xEF\xBB\xBF") {
        rewind($fh);
    }
    $head = fgetcsv($fh, null, ',', '"', '');
    $rows = [];
    while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
        if ($r === [null] || $r === ['']) {
            continue;
        }
        $rows[] = array_combine(array_map('trim', $head), array_pad(array_map('trim', $r), count($head), ''));
    }
    fclose($fh);
    return $rows;
}

function gp1_write_csv(string $path, array $rows, array $columns): void
{
    $fh = fopen($path, 'w');
    fwrite($fh, "\xEF\xBB\xBF");
    fputcsv($fh, $columns, ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($fh, array_map(fn($c) => $r[$c] ?? '', $columns), ',', '"', '');
    }
    fclose($fh);
}

// Days late under §2: part of a day counts as a day. $onTimeUntil is the latest on-time moment.
function gp1_days_late(?string $submittedAt, string $onTimeUntil, string $tz): int
{
    if ($submittedAt === null || trim($submittedAt) === '') {
        return 0;
    }
    $zone = new DateTimeZone($tz);
    $sub = new DateTimeImmutable($submittedAt, $zone);
    $due = new DateTimeImmutable($onTimeUntil, $zone);
    $secs = $sub->getTimestamp() - $due->getTimestamp();
    return $secs <= 0 ? 0 : (int) ceil($secs / 86400);
}

function gp1_fmt(float $n): string
{
    return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
}

// ───────────────────────────── totals and feedback page ─────────────────────────────

// Phase total from a results row (after the marker has filled in the code marks).
function gp1_totals(array $row): array
{
    $checklist = (float) ($row['checklist_total'] ?? 0);
    $code = 0.0;
    $codeMissing = [];
    foreach (array_keys(GP1_CODE) as $k) {
        $v = trim((string) ($row[$k] ?? ''));
        if ($v === '') {
            $codeMissing[] = $k;
        }
        $code += (float) $v;
    }
    $aud = ($row['aud_ok'] ?? '') === 'yes' ? 0 : GP1_AUD_DEDUCTION;
    $fixed = (float) ($row['fixed_deduction'] ?? 0);
    $beforeLate = max(0.0, $checklist + $code - $aud - $fixed);
    $days = (int) ($row['days_late'] ?? 0);
    $late = $days > GP1_LATE_MAX_DAYS ? $beforeLate : min($beforeLate, $days * GP1_LATE_PER_DAY);
    return [
        'checklist' => $checklist, 'code' => $code, 'aud' => $aud, 'before_late' => $beforeLate,
        'days_late' => $days, 'late' => $late, 'total' => max(0.0, $beforeLate - $late),
        'code_missing' => $codeMissing, 'fixed' => $fixed,
    ];
}

function gp1_h(string|int|float|null $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// The checker's per-check results, lowered where the marker set a check's mark lower in the results CSV
// (e.g. a copy that does not run earns no marks), so the pages always agree with the CSV.
function gp1_effective_parts(array $row, array $detail): array
{
    $parts = $detail['parts'] ?? [];
    foreach (GP1_CHECKS as $n => [$label, $ps]) {
        $csv = trim((string) ($row["c$n"] ?? ''));
        if ($csv === '') {
            continue;
        }
        $sum = 0.0;
        foreach ($ps as $p) {
            $sum += (float) ($parts[$p[0]]['mark'] ?? 0);
        }
        if ((float) $csv < $sum) {
            foreach ($ps as $p) {
                if ((float) ($parts[$p[0]]['mark'] ?? 0) > 0) {
                    $parts[$p[0]] = ['mark' => 0, 'max' => $p[2], 'reason' => 'Not counted: the copy does not run, so it earns no marks (brief §1)'];
                }
            }
        }
    }
    return $parts;
}

function gp1_render_feedback(array $row, array $detail): string
{
    $detail['parts'] = gp1_effective_parts($row, $detail);
    $t = gp1_totals($row);
    $rows = '';
    foreach (GP1_CHECKS as $n => [$label, $parts]) {
        foreach ($parts as [$key, $text, $max]) {
            $p = $detail['parts'][$key] ?? ['mark' => 0, 'reason' => 'Not run'];
            $ok = (float) $p['mark'] >= $max;
            $rows .= '<tr class="' . ($ok ? 'ok' : 'lost') . '"><td>' . gp1_h($n) . '</td><td>' . gp1_h($text)
                . ($ok || ($p['reason'] ?? '') === '' ? '' : '<div class="why">' . gp1_h($p['reason']) . '</div>')
                . '</td><td>' . gp1_h(gp1_fmt((float) $p['mark'])) . ' / ' . gp1_h(gp1_fmt($max)) . '</td></tr>';
        }
    }
    $code = '';
    foreach (GP1_CODE as $k => $text) {
        $v = trim((string) ($row[$k] ?? ''));
        $why = '';
        $flags = $detail['code_flags'][$k] ?? [];
        if ($v !== '' && (float) $v < 1 && $flags !== []) {
            $items = array_map(fn($f) => '<li>' . gp1_h($f) . '</li>', array_slice($flags, 0, 8));
            $more = count($flags) > 8 ? '<li>… and ' . (count($flags) - 8) . ' more like these</li>' : '';
            $why = '<div class="why">Where to look:<ul>' . implode('', $items) . $more . '</ul></div>';
        }
        $cls = $v !== '' && (float) $v < 1 ? ' class="lost"' : '';
        $code .= "<tr$cls><td>" . gp1_h($text) . $why . '</td><td>' . ($v === '' ? '—' : gp1_h(gp1_fmt((float) $v))) . ' / 1</td></tr>';
    }
    $adviceList = $detail['advice'] ?? [];
    $adviceHtml = $adviceList === [] ? '' : '<h2>Not marked in Phase 1 — worth fixing</h2><ul>'
        . implode('', array_map(fn($a) => '<li>' . gp1_h($a) . '</li>', $adviceList)) . '</ul>';
    $comment = trim((string) ($row['marker_comment'] ?? ''));
    $late = $t['days_late'] > 0
        ? '<tr><td>Late: ' . gp1_h($t['days_late']) . ' day' . ($t['days_late'] === 1 ? '' : 's') . ' (−20% of the phase per day)</td><td>−' . gp1_h(gp1_fmt($t['late'])) . '</td></tr>'
        : '';
    $fixedHtml = $t['fixed'] > 0
        ? '<tr><td>' . gp1_h(trim((string) ($row['deduction_reason'] ?? '')) ?: 'Deduction') . '</td><td>−' . gp1_h(gp1_fmt($t['fixed'])) . '</td></tr>'
        : '';
    $aud = $t['aud'] > 0
        ? '<tr><td>aud-phase1.pdf missing or does not open</td><td>−' . GP1_AUD_DEDUCTION . '</td></tr>'
        : '<tr><td>aud-phase1.pdf found</td><td>0</td></tr>';
    $when = gp1_h($detail['checked_at'] ?? '');
    $url = gp1_h($detail['url'] ?? '');
    $name = gp1_h($row['name'] ?? '');
    $team = gp1_h($row['team'] ?? '');
    $checklistTotal = gp1_h(gp1_fmt($t['checklist']));
    $sum = gp1_h(gp1_fmt($t['checklist'] + $t['code']));
    $total = gp1_h(gp1_fmt($t['total']));
    $commentHtml = $comment === '' ? '' : '<h2>Comment from the marker</h2><p>' . nl2br(gp1_h($comment)) . '</p>';

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Phase 1 feedback</title>
<style>
body{font-family:system-ui,sans-serif;max-width:900px;margin:2rem auto;padding:0 1rem;color:#222;background:#fff}
table{border-collapse:collapse;width:100%;margin:.5rem 0 1.5rem}
th,td{border:1px solid #ccc;padding:.4rem .5rem;text-align:left;vertical-align:top}
th{background:#f2f2f2} td:last-child{white-space:nowrap;text-align:right}
tr.lost td{background:#fff4f4} .why{color:#a00;font-size:.9em;margin-top:.2rem} .why ul{margin:.2rem 0 0 1.1rem;padding:0}
.total{font-size:1.3rem;font-weight:bold} .small{color:#555;font-size:.9em}
</style>
</head>
<body>
<h1>COMP1230 Group Project — Phase 1 feedback</h1>
<p>{$name} · Team {$team} · Copy checked: {$url}<br><span class="small">Checked {$when}</span></p>
<h2>Checklist (16 marks)</h2>
<table><tr><th>#</th><th>Check</th><th>Mark</th></tr>{$rows}
<tr><th></th><th>Checklist total</th><th>{$checklistTotal} / 16</th></tr></table>
<h2>Code (4 marks)</h2>
<table><tr><th>Criterion</th><th>Mark</th></tr>{$code}</table>
{$commentHtml}
{$adviceHtml}
<h2>Phase 1 total</h2>
<table><tr><td>Checklist + code</td><td>{$sum} / 20</td></tr>{$aud}{$fixedHtml}{$late}
<tr><th>Phase 1 mark</th><th class="total">{$total} / 20</th></tr></table>
<p class="small">This page was written into your project folder by the instructor. It is behind your account's password, so only you
and the instructor can open it. Questions about your mark go to the instructor within one week.</p>
</body>
</html>
HTML;
}

// ───── from gp1-helpers.php ─────
// gp1-helpers.php — Phase 1 functions the Phase 2 checker reuses (taken unchanged from gp1-check.php).

function gp1_group_fields(string $code, array $over): array
{
    return array_merge([
        'course_code' => 'COMP1230',
        'title'       => "$code group",
        'description' => "Checker test group $code. Safe to leave.",
        'meets_at'    => '2026-12-01T14:30',
        'location'    => "$code room",
        'capacity'    => '5',
    ], $over);
}

function gp1_team_page(Gp1Response $team): array
{
    $notes = [];
    if ($team->status !== 200) {
        $why = "team.php returned status {$team->status}";
        return [false, $why, false, $why, $notes];
    }
    $text = gp1_text($team->body);
    $x = gp1_xpath($team->body);

    $fails = [];
    if (!preg_match('/\bTeam\b[^0-9]{0,15}\d{1,3}\b/i', $text)) {
        $fails[] = 'no team number';
    }
    if (!preg_match('/\b(CRN|Section)\b[^0-9]{0,30}\d{5}\b/i', $text)) {
        $fails[] = 'no section (CRN)';
    }
    preg_match_all('/(?<![\d\/.])\d{9}(?![\d\/.])/', $text, $m);
    $ids = array_values(array_unique($m[0]));
    $named = [];
    $stop = ['copy', 'phase', 'video', 'ai', 'declaration', 'declarations', 'link', 'pdf', 'member', 'student', 'id',
        'aud', 'open', 'view', 'https', 'http', 'gblearn', 'com', 'comp', 'assignments', 'project', 'youtube', 'not', 'yet', 'tbd'];
    foreach ($ids as $id) {
        $rows = $x->query("//*[self::tr or self::li or self::p or self::div or self::section or self::article][contains(normalize-space(.), '$id')]");
        if ($rows->length === 0) {
            continue;
        }
        $rowText = gp1_norm($rows->item($rows->length - 1)->textContent);
        $clean = preg_replace('#https?://\S+|\S+\.(pdf|php)\b|\d+#i', ' ', $rowText);
        preg_match_all('/\p{L}[\p{L}\'’-]+/u', $clean, $w);
        $words = array_filter($w[0], fn($word) => !in_array(mb_strtolower($word), $stop, true));
        if (count($words) >= 2) {
            $named[] = $id;
        }
    }
    if (count($ids) < 3) {
        $fails[] = count($ids) . ' student ID(s) shown, not three';
    } elseif (count($named) < 3) {
        $fails[] = 'not every student ID has a full name beside it';
    }
    $ok3a = $fails === [];
    $why3a = 'Team page: ' . implode('; ', $fails);

    $users = [];
    $bad = [];
    foreach ($x->query('//a[@href]') as $a) {
        $href = trim($a->getAttribute('href'));
        if (preg_match('#^https://([a-z]\d{7})\.gblearn\.com/comp1230/assignments/project/?(index\.php)?$#i', $href, $mm)) {
            $users[strtolower($mm[1])] = true;      // a real GBLearn student username, e.g. f6123456
        } elseif (preg_match('#gblearn\.com#i', $href) && !preg_match('#\.(pdf)$#i', $href)) {
            $bad[] = $href;
        }
    }
    $ok3b = count($users) >= 3;
    $why3b = count($users) . ' Copy link(s) to a real student account in the format https://<username>.gblearn.com/comp1230/assignments/project/, not three'
        . ($bad !== [] ? ' (other links: ' . implode(', ', array_slice($bad, 0, 3)) . ')' : '');
    $notes[] = 'Team page IDs: ' . ($ids === [] ? 'none' : implode(' ', $ids)) . '; copy links: ' . (implode(' ', array_keys($users)) ?: 'none');
    return [$ok3a, $why3a, $ok3b, $why3b, $notes];
}

// ═════════════════════════════════ code scan (flags only) ═════════════════════════════════

function gp1_code_scan(string $dir): array
{
    $flags = ['code_sql' => [], 'code_pass' => [], 'code_escape' => [], 'code_shared' => []];
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && strtolower($f->getExtension()) === 'php' && !str_contains($f->getPathname(), '/vendor/')
            && basename($f->getPathname()) !== 'self-check.php') {      // the Phase 2 self-check is not the student's code
            $files[substr($f->getPathname(), strlen($dir) + 1)] = (string) file_get_contents($f->getPathname());
        }
    }
    if ($files === []) {
        return array_map(fn() => ['no PHP files found'], $flags);
    }
    $all = implode("\n", $files);
    $sqlRx = '/\b(SELECT\b.*\bFROM|INSERT\s+INTO|UPDATE\b.*\bSET|DELETE\s+FROM)\b/is';

    // Helpers that wrap htmlspecialchars, e.g. function e($v) { return htmlspecialchars(...); }
    $escapers = ['htmlspecialchars', 'htmlentities', 'intval', 'count', 'number_format', 'json_encode', 'urlencode', 'rawurlencode'];
    foreach ($files as $src) {
        if (preg_match_all('/function\s+(\w+)\s*\([^)]*\)[^{]*\{(.{0,400}?)\}/s', $src, $m, PREG_SET_ORDER)) {
            foreach ($m as $fn) {
                if (stripos($fn[2], 'htmlspecialchars') !== false || stripos($fn[2], 'htmlentities') !== false) {
                    $escapers[] = strtolower($fn[1]);
                }
            }
        }
    }

    foreach ($files as $name => $src) {
        $tokens = @token_get_all($src);
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            // SQL in a double-quoted string with a variable inside it.
            if ($t === '"') {
                $j = $i + 1;
                $lit = '';
                $hasVar = false;
                $line = null;
                while ($j < $count && $tokens[$j] !== '"') {
                    if (is_array($tokens[$j])) {
                        $line ??= $tokens[$j][2];
                        if ($tokens[$j][0] === T_ENCAPSED_AND_WHITESPACE) {
                            $lit .= $tokens[$j][1];
                        } elseif (in_array($tokens[$j][0], [T_VARIABLE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                            $hasVar = true;
                        }
                    }
                    $j++;
                }
                if ($hasVar && preg_match($sqlRx, $lit)) {
                    $flags['code_sql'][] = "$name line $line: variable inside an SQL string";
                }
                $i = $j;
                continue;
            }
            // SQL string joined to a variable with the . operator.
            if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && preg_match($sqlRx, $t[1])) {
                $prev = gp1_tok_neighbour($tokens, $i, -1);
                $next = gp1_tok_neighbour($tokens, $i, 1);
                if ($prev === '.' || $next === '.') {
                    $flags['code_sql'][] = "$name line {$t[2]}: SQL string joined with . to another value";
                }
            }
            // ->query("...") or ->exec(...) with a variable in the call.
            if (is_array($t) && $t[0] === T_STRING && in_array(strtolower($t[1]), ['query', 'exec'], true)
                && gp1_tok_neighbour($tokens, $i, -1) === '->') {
                $depth = 0;
                for ($j = $i + 1; $j < $count; $j++) {
                    $tj = $tokens[$j];
                    if ($tj === '(') {
                        $depth++;
                    } elseif ($tj === ')') {
                        if (--$depth === 0) {
                            break;
                        }
                    } elseif (is_array($tj) && $tj[0] === T_VARIABLE && $depth > 0) {
                        $flags['code_sql'][] = "$name line {$t[2]}: ->{$t[1]}() called with a variable";
                        break;
                    }
                }
            }
            // echo / print / <?= of a variable without an escaping function.
            if (is_array($t) && in_array($t[0], [T_ECHO, T_PRINT, T_OPEN_TAG_WITH_ECHO], true)) {
                $hasVar = false;
                $escaped = false;
                $afterQuestion = false;      // in "$x === 'a' ? 'b' : 'c'" only the branches are printed
                for ($j = $i + 1; $j < $count; $j++) {
                    $tj = $tokens[$j];
                    if ($tj === ';' || (is_array($tj) && $tj[0] === T_CLOSE_TAG)) {
                        break;
                    }
                    if ($tj === '?' && !$afterQuestion) {
                        $afterQuestion = true;
                        $hasVar = false;
                        continue;
                    }
                    if (is_array($tj) && $tj[0] === T_VARIABLE) {
                        $hasVar = true;
                    }
                    if (is_array($tj) && $tj[0] === T_STRING && in_array(strtolower($tj[1]), $escapers, true)) {
                        $escaped = true;
                    }
                    if (is_array($tj) && in_array($tj[0], [T_INT_CAST, T_DOUBLE_CAST], true)) {
                        $escaped = true;
                    }
                }
                if ($hasVar && !$escaped) {
                    $flags['code_escape'][] = "$name line {$t[2]}: value printed without htmlspecialchars()";
                }
            }
        }
        // Database details outside db.php.
        if (strtolower(basename($name)) !== 'db.php' && preg_match('/new\s+PDO\s*\(|mysql:host|dbname\s*=/i', $src, $mm, PREG_OFFSET_CAPTURE)) {
            $line = substr_count(substr($src, 0, $mm[0][1]), "\n") + 1;
            $flags['code_shared'][] = "$name line $line: database connection details outside db.php";
        }
    }

    if (!preg_match('/\bpassword_hash\s*\(/', $all)) {
        $flags['code_pass'][] = 'password_hash() not found';
    }
    if (!preg_match('/\bpassword_verify\s*\(/', $all)) {
        $flags['code_pass'][] = 'password_verify() not found';
    }
    // session_regenerate_id(true) must run on login: in login.php or a file it includes (two levels deep).
    $regen = '/session_regenerate_id\s*\(\s*true\s*\)/i';
    if (!preg_match($regen, $all)) {
        $flags['code_pass'][] = 'session_regenerate_id(true) not found';
    } elseif (isset($files['login.php'])) {
        $seen = [];
        $queue = ['login.php'];
        $found = false;
        for ($depth = 0; $depth < 3 && $queue !== [] && !$found; $depth++) {
            $next = [];
            foreach ($queue as $fname) {
                if (isset($seen[$fname]) || !isset($files[$fname])) {
                    continue;
                }
                $seen[$fname] = true;
                if (preg_match($regen, $files[$fname])) {
                    $found = true;
                    break;
                }
                if (preg_match_all('/\b(?:require|include)(?:_once)?\b[^;]*?[\'"]([^\'"]+\.php)[\'"]/i', $files[$fname], $inc)) {
                    foreach ($inc[1] as $path) {
                        $rel = ltrim(preg_replace('#^(\./|/)#', '', $path), '/');
                        $next[] = isset($files[$rel]) ? $rel : basename($rel);
                    }
                }
            }
            $queue = $next;
        }
        if (!$found) {
            $flags['code_pass'][] = 'session_regenerate_id(true) is not in login.php or the files it includes — check it runs on login';
        }
    }

    // Header copied into pages: count files that contain their own <html> or <!DOCTYPE>.
    $withHtml = array_keys(array_filter($files, fn($s) => preg_match('/<!DOCTYPE|<html\b/i', $s)));
    if (count($withHtml) > 2) {
        $flags['code_shared'][] = count($withHtml) . ' files contain their own <!DOCTYPE>/<html> (' . implode(', ', array_slice($withHtml, 0, 6)) . ') — header copied?';
    }
    // Add the source line to each "file line N" flag, so the marker can decide without opening the file.
    foreach ($flags as $k => $list) {
        $out = [];
        foreach (array_values(array_unique($list)) as $f) {
            if (preg_match('/^(.+?) line (\d+):/', $f, $m) && isset($files[$m[1]])) {
                $lines = explode("\n", $files[$m[1]]);
                $src = trim(preg_replace('/\s+/', ' ', $lines[(int) $m[2] - 1] ?? ''));
                if ($src !== '') {
                    $f .= ' — ' . (mb_strlen($src) > 140 ? mb_substr($src, 0, 140) . '…' : $src);
                }
            }
            $out[] = $f;
        }
        $flags[$k] = $out;
    }
    return $flags;
}

function gp1_tok_neighbour(array $tokens, int $i, int $dir): ?string
{
    for ($j = $i + $dir; $j >= 0 && $j < count($tokens); $j += $dir) {
        $t = $tokens[$j];
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        if (is_array($t) && $t[0] === T_OBJECT_OPERATOR) {
            return '->';
        }
        return is_array($t) ? $t[1] : $t;
    }
    return null;
}

// ───── from gp2-lib.php ─────
// gp2-lib.php — shared code for the COMP1230 Group Project Phase 2 checker and publisher.
// Rubric: COMP1230-Group-Project-Brief §5.7 (checklist 22, code 8, AI declaration −3, Team page −2), §2 late rule.
// The browser, HTML, CSV and date helpers come from the Phase 1 library (gp1-lib.php), unchanged.


const GP2_PHASE_MAX = 30;
const GP2_CHECKLIST_MAX = 22;
const GP2_AUD_DEDUCTION = 3;
const GP2_TEAM_DEDUCTION = 2;
const GP2_LATE_PER_DAY = 6;           // 20% of the 30-mark phase per day late, §2
const GP2_LATE_MAX_DAYS = 5;
const GP2_DUE = '2026-11-22 23:59:59';

// Checklist items, exactly as §5.7 lists them. Each part is [key, text, marks].
const GP2_CHECKS = [
    1  => ['Phase 1 still works', [
        ['1a', 'The home page lists the two sample groups and tester1 can log in', 1],
        ['1b', 'A new group can be created', 1]]],
    2  => ['The home page has a Places left column', [
        ['2a', 'Each sample group shows capacity − 1 places left, because its owner is a member', 1],
        ['2b', 'A group shows one place fewer after someone joins', 1]]],
    3  => ['group.php?id=N shows one group', [
        ['3a', 'The group page shows the title, course, time, place and capacity', 1],
        ['3b', 'The group page lists its members\' display names, including the owner', 1]]],
    4  => ['Joining a group adds the user to its member list', [
        ['4', 'Joining a group adds the user to its member list', 2]]],
    5  => ['Leaving a group removes the user from its member list', [
        ['5', 'Leaving a group removes the user from its member list', 2]]],
    6  => ['Joining a full group is refused', [
        ['6', 'Joining a full group shows "This study group is full." and does not add the user', 2]]],
    7  => ['A user who is not the owner cannot edit or delete', [
        ['7a', 'Not the owner: opening the edit page gives 403 and "You can only change your own study groups."', 1],
        ['7b', 'Not the owner: a POST with a valid token to group-edit.php?id=N gives 403 and changes nothing', 1],
        ['7c', 'Not the owner: a POST with a valid token to group-delete.php gives 403 and the group stays', 1]]],
    8  => ['The owner can still edit and delete their own group', [
        ['8', 'The owner can still edit and delete their own group', 1]]],
    9  => ['CSRF token on every POST form', [
        ['9a', 'Every POST form on the register, login, create, edit, home and group pages has a hidden csrf field', 1],
        ['9b', 'Logged in, creating a group without the token gives 403 and adds nothing', 1],
        ['9c', 'Logged in, deleting your own group without the token gives 403 and the group stays', 1]]],
    10 => ['my-groups.php lists both kinds of group', [
        ['10a', 'my-groups.php lists a group the user owns', 1],
        ['10b', 'my-groups.php lists a group the user joined', 1]]],
    11 => ['A logged-out join is redirected', [
        ['11', 'A logged-out POST to group-join.php, with a valid token from the same session, redirects to login.php', 1]]],
];

// Code criteria, exactly as §5.7 lists them, 2 marks each. The marker decides; the scan only flags.
const GP2_CODE = [
    'code_csrf'   => 'The CSRF token is made with bin2hex(random_bytes(32)), kept in the session, and checked with hash_equals() once for every POST, before anything changes',
    'code_owner'  => 'Edit and delete check the owner on the server, from the database, before any change; the "full" rule and the member rules for joining and leaving are checked on the server',
    'code_sql'    => 'Every query is a prepared statement with placeholders (1), and the places-left count comes from one SQL query that uses JOIN, COUNT and GROUP BY (1)',
    'code_escape' => 'Every value from the user or the database is printed with htmlspecialchars(), including inside attributes; the header, footer and token functions are shared',
];
const GP2_CODE_MAX = 2;

// ───────────────────────────── totals ─────────────────────────────

function gp2_totals(array $row): array
{
    $checklist = (float) ($row['checklist_total'] ?? 0);
    $code = 0.0;
    $codeMissing = [];
    foreach (array_keys(GP2_CODE) as $k) {
        $v = trim((string) ($row[$k] ?? ''));
        if ($v === '') {
            $codeMissing[] = $k;
        }
        $code += min(GP2_CODE_MAX, (float) $v);
    }
    $aud = ($row['aud_ok'] ?? '') === 'yes' ? 0 : GP2_AUD_DEDUCTION;
    $team = ($row['team_ok'] ?? '') === 'yes' ? 0 : GP2_TEAM_DEDUCTION;
    $fixed = (float) ($row['fixed_deduction'] ?? 0);
    $beforeLate = max(0.0, $checklist + $code - $aud - $team - $fixed);
    $days = (int) ($row['days_late'] ?? 0);
    $late = $days > GP2_LATE_MAX_DAYS ? $beforeLate : min($beforeLate, $days * GP2_LATE_PER_DAY);
    return [
        'checklist' => $checklist, 'code' => $code, 'aud' => $aud, 'team' => $team, 'fixed' => $fixed,
        'before_late' => $beforeLate, 'days_late' => $days, 'late' => $late,
        'total' => max(0.0, $beforeLate - $late), 'code_missing' => $codeMissing,
    ];
}

// The checker's per-check results, lowered where the marker set a check lower in the results CSV.
function gp2_effective_parts(array $row, array $detail): array
{
    $parts = $detail['parts'] ?? [];
    foreach (GP2_CHECKS as $n => [$label, $ps]) {
        $csv = trim((string) ($row["c$n"] ?? ''));
        if ($csv === '') {
            continue;
        }
        $sum = 0.0;
        foreach ($ps as $p) {
            $sum += (float) ($parts[$p[0]]['mark'] ?? 0);
        }
        if ((float) $csv < $sum) {
            foreach ($ps as $p) {
                if ((float) ($parts[$p[0]]['mark'] ?? 0) > 0) {
                    $parts[$p[0]] = ['mark' => 0, 'max' => $p[2], 'reason' => 'Not counted: the copy does not run, so it earns no marks (brief §5.0)'];
                }
            }
        }
    }
    return $parts;
}

// ───────────────────────────── feedback page ─────────────────────────────

function gp2_render_feedback(array $row, array $detail): string
{
    $detail['parts'] = gp2_effective_parts($row, $detail);
    $t = gp2_totals($row);
    $h = 'gp1_h';
    $f = 'gp1_fmt';
    $rows = '';
    foreach (GP2_CHECKS as $n => [$label, $parts]) {
        foreach ($parts as [$key, $text, $max]) {
            $p = $detail['parts'][$key] ?? ['mark' => 0, 'reason' => 'Not run'];
            $ok = (float) $p['mark'] >= $max;
            $rows .= '<tr class="' . ($ok ? 'ok' : 'lost') . '"><td>' . $h($n) . '</td><td>' . $h($text)
                . ($ok || ($p['reason'] ?? '') === '' ? '' : '<div class="why">' . $h($p['reason']) . '</div>')
                . '</td><td>' . $h($f((float) $p['mark'])) . ' / ' . $h($f($max)) . '</td></tr>';
        }
    }
    $code = '';
    foreach (GP2_CODE as $k => $text) {
        $v = trim((string) ($row[$k] ?? ''));
        $why = '';
        $flags = $detail['code_flags'][$k] ?? [];
        if ($v !== '' && (float) $v < GP2_CODE_MAX && $flags !== []) {
            $items = array_map(fn($x) => '<li>' . $h($x) . '</li>', array_slice($flags, 0, 8));
            $more = count($flags) > 8 ? '<li>… and ' . (count($flags) - 8) . ' more like these</li>' : '';
            $why = '<div class="why">Where to look:<ul>' . implode('', $items) . $more . '</ul></div>';
        }
        $cls = $v !== '' && (float) $v < GP2_CODE_MAX ? ' class="lost"' : '';
        $code .= "<tr$cls><td>" . $h($text) . $why . '</td><td>' . ($v === '' ? '—' : $h($f((float) $v))) . ' / ' . GP2_CODE_MAX . '</td></tr>';
    }
    $adviceList = $detail['advice'] ?? [];
    $adviceHtml = $adviceList === [] ? '' : '<h2>Not marked — worth fixing before Phase 3</h2><ul>'
        . implode('', array_map(fn($a) => '<li>' . $h($a) . '</li>', $adviceList)) . '</ul>';
    $comment = trim((string) ($row['marker_comment'] ?? ''));
    $commentHtml = $comment === '' ? '' : '<h2>Comment from the marker</h2><p>' . nl2br($h($comment)) . '</p>';
    $aud = $t['aud'] > 0
        ? '<tr class="lost"><td>aud-phase2.pdf missing or does not open</td><td>−' . GP2_AUD_DEDUCTION . '</td></tr>'
        : '<tr><td>aud-phase2.pdf found</td><td>0</td></tr>';
    $teamWhy = trim((string) ($row['team_reason'] ?? ''));
    $team = $t['team'] > 0
        ? '<tr class="lost"><td>Team page missing or incomplete' . ($teamWhy !== '' ? '<div class="why">' . $h($teamWhy) . '</div>' : '') . '</td><td>−' . GP2_TEAM_DEDUCTION . '</td></tr>'
        : '<tr><td>Team page complete</td><td>0</td></tr>';
    $fixed = $t['fixed'] > 0
        ? '<tr class="lost"><td>' . ($h(trim((string) ($row['deduction_reason'] ?? ''))) ?: 'Deduction') . '</td><td>−' . $h($f($t['fixed'])) . '</td></tr>'
        : '';
    $late = $t['days_late'] > 0
        ? '<tr class="lost"><td>Late: ' . $h($t['days_late']) . ' day' . ($t['days_late'] === 1 ? '' : 's') . ' (−20% of the phase per day)</td><td>−' . $h($f($t['late'])) . '</td></tr>'
        : '';
    $when = $h($detail['checked_at'] ?? '');
    $url = $h($detail['url'] ?? '');
    $name = $h($row['name'] ?? '');
    $teamNo = $h($row['team'] ?? '');
    $checklistTotal = $h($f($t['checklist']));
    $codeTotal = $h($f($t['code']));
    $sum = $h($f($t['checklist'] + $t['code']));
    $total = $h($f($t['total']));

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Phase 2 feedback</title>
<style>
body{font-family:system-ui,sans-serif;max-width:900px;margin:2rem auto;padding:0 1rem;color:#222;background:#fff}
table{border-collapse:collapse;width:100%;margin:.5rem 0 1.5rem}
th,td{border:1px solid #ccc;padding:.4rem .5rem;text-align:left;vertical-align:top}
th{background:#f2f2f2} td:last-child,th:last-child{white-space:nowrap;text-align:right}
tr.lost td{background:#fff4f4} .why{color:#a00;font-size:.9em;margin-top:.2rem} .why ul{margin:.2rem 0 0 1.1rem;padding:0}
.total{font-size:1.3rem;font-weight:bold} .small{color:#555;font-size:.9em}
</style>
</head>
<body>
<h1>COMP1230 Group Project — Phase 2 feedback</h1>
<p>{$name} · Team {$teamNo} · Copy checked: {$url}<br><span class="small">Checked {$when}</span></p>
<h2>Checklist (22 marks)</h2>
<table><tr><th>#</th><th>Check</th><th>Mark</th></tr>{$rows}
<tr><th></th><th>Checklist total</th><th>{$checklistTotal} / 22</th></tr></table>
<h2>Code (8 marks)</h2>
<table><tr><th>Criterion</th><th>Mark</th></tr>{$code}
<tr><th>Code total</th><th>{$codeTotal} / 8</th></tr></table>
{$commentHtml}
{$adviceHtml}
<h2>Phase 2 total</h2>
<table><tr><td>Checklist + code</td><td>{$sum} / 30</td></tr>{$aud}{$team}{$fixed}{$late}
<tr><th>Phase 2 mark</th><th class="total">{$total} / 30</th></tr></table>
<p class="small">This page was written into your project folder by the instructor. It is behind your account's password, so only you
and the instructor can open it. Questions about your mark go to the instructor within one week.</p>
</body>
</html>
HTML;
}

// ───── from gp2-checks.php ─────
// gp2-checks.php — the Phase 2 checklist (brief §5.7) and code scan. Used by gp2-check.php (marking)
// and built into self-check.php (students). Needs gp2-lib.php.

// ═════════════════════════════════ page helpers ═════════════════════════════════

// The "Places left" value in the table row that contains $title, from the column headed "Places left".
function gp2_places_left(string $html, string $title): ?int
{
    $x = gp1_xpath($html);
    $lit = gp1_xpath_literal($title);
    foreach ($x->query('//table') as $table) {
        $col = null;
        foreach ($x->query('.//tr[th]', $table) as $hr) {
            $i = 0;
            foreach ($x->query('./th|./td', $hr) as $cell) {
                if (preg_match('/places\s*left/i', gp1_norm($cell->textContent))) {
                    $col = $i;
                }
                $span = (int) ($cell->getAttribute('colspan') ?: 1);
                $i += max(1, $span);
            }
            if ($col !== null) {
                break;
            }
        }
        if ($col === null) {
            continue;
        }
        foreach ($x->query(".//tr[contains(normalize-space(.), $lit)]", $table) as $tr) {
            $cells = iterator_to_array($x->query('./td|./th', $tr));
            $i = 0;
            foreach ($cells as $cell) {
                if ($i === $col) {
                    $v = gp1_norm($cell->textContent);
                    return preg_match('/-?\d+/', $v, $m) ? (int) $m[0] : null;
                }
                $i += max(1, (int) ($cell->getAttribute('colspan') ?: 1));
            }
        }
    }
    return null;
}

function gp2_has_places_column(string $html): bool
{
    $x = gp1_xpath($html);
    foreach ($x->query('//th|//thead//td') as $cell) {
        if (preg_match('/places\s*left/i', gp1_norm($cell->textContent))) {
            return true;
        }
    }
    return false;
}

// A group's id from the row that contains $title: href="group.php?id=N" or "group-edit.php?id=N".
function gp2_group_id(string $html, string $title): ?int
{
    $x = gp1_xpath($html);
    $lit = gp1_xpath_literal($title);
    foreach (['tr', 'li', 'article', 'div'] as $tag) {
        $rows = $x->query("//{$tag}[contains(normalize-space(.), $lit)]");
        for ($i = $rows->length - 1; $i >= 0; $i--) {
            foreach ($x->query('.//a[@href]', $rows->item($i)) as $a) {
                if (preg_match('/(?:^|\/)group(?:-edit)?\.php\?id=(\d+)(?:&|$)/', trim($a->getAttribute('href')), $m)) {
                    return (int) $m[1];
                }
            }
        }
    }
    return null;
}

// Every form with method="post" on the page, and whether it has a hidden field named csrf (or *csrf*).
function gp2_post_forms(string $html): array
{
    $x = gp1_xpath($html);
    $out = [];
    foreach ($x->query('//form') as $form) {
        if (strtolower(trim($form->getAttribute('method'))) !== 'post') {
            continue;
        }
        $action = trim($form->getAttribute('action')) ?: '(this page)';
        $names = [];
        foreach ($x->query('.//input[@type="hidden"][@name]', $form) as $in) {
            $names[] = $in->getAttribute('name');
        }
        $exact = in_array('csrf', $names, true);
        $like = array_values(array_filter($names, fn($n) => stripos($n, 'csrf') !== false));
        $out[] = ['action' => $action, 'exact' => $exact, 'has' => $exact || $like !== [], 'names' => $names];
    }
    return $out;
}

// Visible text with a space between elements, so "<th>Capacity</th><td>2</td>" reads "Capacity 2".
function gp2_text(string $html): string
{
    $html = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html);
    $html = preg_replace('#<(head)\b.*?</head>#is', ' ', $html);
    return gp1_norm(strip_tags(str_replace('<', ' <', $html)));
}

function gp2_text_has(string $html, string $needle): bool
{
    return str_contains(gp1_text($html), $needle);
}

// Position of $needle in the visible text, or null.
function gp2_pos(string $text, string $needle): ?int
{
    $p = mb_stripos($text, $needle);
    return $p === false ? null : $p;
}

// Is $title listed under the heading $want (and not under the other heading) on my-groups.php?
function gp2_in_section(string $html, string $title, string $want, string $other): bool
{
    $t = gp1_text($html);
    $w = gp2_pos($t, $want);
    $o = gp2_pos($t, $other);
    if ($w === null) {
        return false;
    }
    $start = $w;
    $end = ($o !== null && $o > $w) ? $o : mb_strlen($t);
    return mb_stripos(mb_substr($t, $start, $end - $start), $title) !== false;
}

// ═════════════════════════════════ the checklist ═════════════════════════════════

// $expectedTeam: the student IDs of the student's D2L team (from the roster), or null if not known.
function gp2_run_checks(string $base, ?string $auth, int $timeout, ?string $resolve, ?array $expectedTeam = null, ?callable $progress = null): array
{
    $parts = [];
    $set = function (string $key, float $mark, string $reason = '') use (&$parts) {
        $max = 0;
        foreach (GP2_CHECKS as [$l, $ps]) {
            foreach ($ps as $p) {
                if ($p[0] === $key) {
                    $max = $p[2];
                }
            }
        }
        $parts[$key] = ['mark' => min($mark, $max), 'max' => $max, 'reason' => $mark >= $max ? '' : $reason];
    };
    $say = fn(string $s) => $progress !== null ? $progress($s) : null;
    $notes = [];
    $advice = [];
    $new = function () use ($auth, $timeout, $resolve) {
        $b = new Gp1Browser($auth, $timeout, $resolve);
        $b->sendHidden = true;     // §5.6: every test POST sends the token from a form on the page just opened
        return $b;
    };
    // A POST that leaves out the hidden fields (the missing-token tests of check 9).
    $postNoToken = function (Gp1Browser $b, string $url, array $fields) {
        $b->sendHidden = false;
        $r = $b->post($url, $fields);
        $b->sendHidden = true;
        return $r;
    };
    $u = fn(string $page) => $base . $page;
    $code = 'chk' . substr(str_shuffle('abcdefghijkmnpqrstuvwxyz23456789'), 0, 6);
    $tag = substr($code, 3);
    $status = 'checked';
    $notRun = fn(string $why) => "Not tested: $why";

    // ── 1a · the home page and tester1 ──
    $say('Opening the home page');
    $anon = $new();
    $home = $anon->get($u('index.php'));
    if ($home->status === 0) {
        foreach (GP2_CHECKS as [$l, $ps]) {
            foreach ($ps as $p) {
                $set($p[0], 0, 'The copy could not be reached: ' . $home->error);
            }
        }
        return ['parts' => $parts, 'checklist' => 0.0, 'aud_ok' => false, 'team_ok' => false, 'team_reason' => 'Copy unreachable',
            'notes' => ['Copy unreachable: ' . $home->error], 'status' => 'unreachable',
            'detail' => ['parts' => $parts, 'code' => $code, 'advice' => []]];
    }
    if ($home->status === 401) {
        $status = 'REVIEW: 401';
        $notes[] = 'GBLearn returned 401: the login for this site was refused. Marks below are not valid.';
    }
    $samples = ['PDO practice session' => 4, 'HTML and CSS review' => 6];
    $homeErr = gp1_has_php_error($home->body);
    $missing = array_values(array_filter(array_keys($samples), fn($s) => !gp2_text_has($home->body, $s)));

    $t1 = $new();
    $t1->get($u('login.php'));
    $r = $t1->post($u('login.php'), ['username' => 'tester1', 'password' => 'Study-1230']);
    $t1In = gp1_shows_logged_in_as($r->body, 'Tester One') || gp1_shows_logged_in_as($t1->get($u('index.php'))->body, 'Tester One');
    $why = [];
    if ($home->status !== 200) {
        $why[] = "index.php returned status {$home->status}";
    } elseif ($homeErr !== null) {
        $why[] = "index.php shows PHP error text: \"$homeErr\"";
    }
    if ($missing !== []) {
        $why[] = 'not on the home page: ' . implode(', ', array_map(fn($s) => "\"$s\"", $missing));
    }
    if (!$t1In) {
        $seen = gp1_logged_in_as($r->body);
        $why[] = $r->status === 403
            ? 'logging in as tester1 gave 403 (is the csrf field in the login form?)'
            : 'after logging in as tester1, no page shows "Logged in as Tester One"' . ($seen !== null ? " (it shows \"Logged in as $seen\")" : '');
    }
    $set('1a', $why === [] ? 1 : 0, ucfirst(implode('; ', $why)));

    // ── The checker's own users: owner A, member B, third user C ──
    $say('Registering the checker\'s users');
    $opens = fn(Gp1Browser $b) => $b->get($u('my-groups.php'), false)->status === 200 || $b->get($u('group-create.php'), false)->status === 200;
    $users = [];
    foreach (['a' => 'Owner', 'b' => 'Member', 'c' => 'Third'] as $k => $role) {
        $display = "Chk $role $tag";
        $b = $new();
        $b->get($u('register.php'));
        $r = $b->post($u('register.php'), ['username' => $code . $k, 'display_name' => $display,
            'password' => 'Chk-pass-1230', 'password_confirm' => 'Chk-pass-1230']);
        $in = gp1_shows_logged_in_as($r->body, $display) || $opens($b);
        $users[$k] = $in ? ['b' => $b, 'name' => $display] : null;
        if (!$in) {
            $why = $r->status === 403 ? 'register.php gave 403 (is the csrf field in the register form?)'
                : (($e = gp1_has_php_error($r->body)) !== null ? "PHP error text: \"$e\"" : 'the new user was not logged in');
            $notes[] = "Could not register the checker's user $display: $why";
        }
    }
    // Fallbacks so one broken page does not cost every mark: tester1 as the owner, tester2 as the member.
    $t1Ok = $t1In || $opens($t1);
    if ($users['a'] === null && $t1Ok) {
        $users['a'] = ['b' => $t1, 'name' => 'Tester One'];
        $notes[] = 'The owner tests used tester1';
    }
    if ($users['b'] === null) {
        $t2 = $new();
        $t2->get($u('login.php'));
        $t2->post($u('login.php'), ['username' => 'tester2', 'password' => 'Study-1230']);
        if ($opens($t2)) {
            $users['b'] = ['b' => $t2, 'name' => 'Tester Two'];
            $notes[] = 'The member tests used tester2';
        }
    }
    [$A, $B, $C] = [$users['a'], $users['b'], $users['c']];
    $noLogin = 'the checker could not log in or register a user';

    // ── 1b · create two groups as A: GA (capacity 2) and GB (capacity 4) ──
    $say('Creating groups');
    $ga = "$code join test";
    $gb = "$code second group";
    $gaId = $gbId = null;
    $createFields = fn(string $title, string $cap, string $where) => gp1_group_fields($code, ['title' => $title, 'capacity' => $cap, 'location' => $where]);
    if ($A === null) {
        $set('1b', 0, $notRun($noLogin));
    } else {
        $A['b']->get($u('group-create.php'));
        $r = $A['b']->post($u('group-create.php'), $createFields($ga, '2', "$code room A"));
        $h = $A['b']->get($u('index.php'));
        $found = gp1_row_text($h->body, $ga) !== null;
        $why = "The new group \"$ga\" does not appear on the home page";
        if ($r->status === 403) {
            $why .= ' (the create POST gave 403: is the csrf field in the create form?)';
        } elseif (($errs = gp1_error_texts($r->body)) !== []) {
            $why .= ' (the form showed the error "' . $errs[0] . '")';
        } elseif (($e = gp1_has_php_error($r->body)) !== null) {
            $why .= " (the page shows PHP error text: \"$e\")";
        }
        $set('1b', $found ? 1 : 0, $why);
        $gaId = $found ? gp2_group_id($h->body, $ga) : null;
        $A['b']->get($u('group-create.php'));
        $A['b']->post($u('group-create.php'), $createFields($gb, '4', "$code room B"));
        $h = $A['b']->get($u('index.php'));
        $gbId = gp2_group_id($h->body, $gb);
        if ($found && $gaId === null) {
            $notes[] = 'No link to group.php?id=N or group-edit.php?id=N in the new group\'s row, so the group tests could not run';
        }
    }
    $noGroup = $A === null ? $noLogin : 'the checker needs a group it created, with a link to group.php?id=N (check 1)';

    // ── 2a · sample groups show capacity − 1 ──
    $homeNow = ($A['b'] ?? $anon)->get($u('index.php'))->body;
    if (!gp2_has_places_column($homeNow)) {
        $set('2a', 0, 'The home page has no column headed "Places left"');
        $set('2b', 0, 'The home page has no column headed "Places left"');
        $placesCol = false;
    } else {
        $placesCol = true;
        $bad = [];
        foreach ($samples as $title => $cap) {
            $v = gp2_places_left($homeNow, $title);
            if ($v !== $cap - 1) {
                $bad[] = "\"$title\" shows " . ($v === null ? 'no number' : $v) . ', expected ' . ($cap - 1);
            }
        }
        $set('2a', $bad === [] ? 1 : 0, 'Places left: ' . implode('; ', $bad)
            . ' (the owner counts as a member: import phase2.sql, and leave only the owner in each sample group)');
    }
    $gaBefore = $gaId !== null && $placesCol ? gp2_places_left($homeNow, $ga) : null;

    // ── 3a · the group page shows the details ──
    $say('Checking the group page');
    if ($gaId === null) {
        $set('3a', 0, $notRun($noGroup));
    } else {
        $gp = $anon->get($u("group.php?id=$gaId"));
        $t = gp2_text($gp->body);
        $lack = [];
        if ($gp->status !== 200) {
            $lack[] = "group.php?id=$gaId returned status {$gp->status}";
        } else {
            foreach (['title' => $ga, 'course' => 'COMP1230', 'place' => "$code room A"] as $what => $needle) {
                if (mb_stripos($t, $needle) === false) {
                    $lack[] = "$what (\"$needle\")";
                }
            }
            if (!preg_match('/2026-12-01|14:30|2:30|Dec(ember)?\.?\s+0?1\b|\b0?1\s+Dec/i', $t)) {
                $lack[] = 'time (1 December 2026, 14:30)';
            }
            if (!preg_match('/\b2\b/', str_replace([$ga, $code, '2026', '1230'], ' ', $t))) {
                $lack[] = 'capacity (2)';
            }
        }
        $set('3a', $lack === [] ? 1 : 0, $gp->status !== 200 ? $lack[0] : 'The group page does not show: ' . implode(', ', $lack));
        if (($e = gp1_has_php_error($gp->body)) !== null) {
            $notes[] = "group.php shows PHP error text: \"$e\"";
        }
    }

    // The member list is read logged out, so the "Logged in as" line never counts as a member.
    $members = fn(int $id) => gp1_text($anon->get($u("group.php?id=$id"))->body);
    $groupPageB = '';

    // ── 4 · B joins GA ──
    $say('Joining a group');
    $joined = false;
    if ($gaId === null || $B === null) {
        $set('4', 0, $notRun($gaId === null ? $noGroup : $noLogin));
    } else {
        $before = $members($gaId);
        $gpB = $B['b']->get($u("group.php?id=$gaId"));
        $groupPageB = $gpB->body;
        $hasForm = array_filter(gp2_post_forms($gpB->body), fn($f) => str_contains($f['action'], 'group-join.php')) !== [];
        $r = $B['b']->post($u('group-join.php'), ['id' => (string) $gaId]);
        $after = $members($gaId);
        $joined = !str_contains($before, $B['name']) && str_contains($after, $B['name']);
        $why = "After {$B['name']} sent a POST to group-join.php with id=$gaId, the group page does not list \"{$B['name']}\"";
        if ($r->status === 403) {
            $why .= ' (the join POST gave 403: is the csrf field in the join form?)';
        } elseif ($r->status === 404 || $r->status === 0) {
            $why .= " (group-join.php returned status {$r->status})";
        } elseif (($e = gp1_has_php_error($r->body)) !== null) {
            $why .= " (PHP error text: \"$e\")";
        }
        $set('4', $joined ? 2 : 0, $why);
        if (!$hasForm) {
            $advice[] = 'The group page has no Join form (a POST form to group-join.php) for a logged-in user who is not a member (§5.3).';
        }
    }

    // ── 3b · members listed, owner included ──
    if ($gaId === null) {
        $set('3b', 0, $notRun($noGroup));
    } else {
        $list = $members($gaId);
        $need = [$A['name']];
        if ($joined) {
            $need[] = $B['name'];
        }
        // A name counts when it appears after the word "Member(s)", so "Created by …" alone is not a member list.
        $mpos = preg_match('/\bmembers?\b/i', $list, $mm, PREG_OFFSET_CAPTURE) ? $mm[0][1] : null;
        $lack = array_values(array_filter($need, fn($n) => $mpos === null || !str_contains(substr($list, $mpos), $n)));
        $set('3b', $lack === [] ? 1 : 0, 'The group page does not list: ' . implode(', ', array_map(fn($n) => "\"$n\"", $lack))
            . ' in a member list' . ($mpos === null ? ' (no "Members" heading or label found)' : '')
            . (in_array($A['name'], $lack, true) ? ' — the owner is a member of their own group (§5.3)' : ''));
        if (!$joined) {
            $notes[] = 'Check 3b looked for the owner only, because joining did not work';
        }
    }

    // ── 2b · one place fewer after B joins ──
    if ($placesCol) {
        if ($gaId === null || $B === null) {
            $set('2b', 0, $notRun($gaId === null ? $noGroup : $noLogin));
        } else {
            $gaAfter = gp2_places_left(($A['b'] ?? $anon)->get($u('index.php'))->body, $ga);
            $ok = $gaBefore !== null && $gaAfter !== null && $gaAfter === $gaBefore - 1;
            $set('2b', $ok ? 1 : 0, $joined
                ? "\"$ga\" showed " . ($gaBefore ?? 'no number') . ' places left before someone joined and ' . ($gaAfter ?? 'no number') . ' after'
                : $notRun('joining did not work (check 4)'));
        }
    }

    // ── 6 · C tries to join GA, which is now full (capacity 2: owner + B) ──
    $say('Joining a full group');
    if ($gaId === null || $C === null || !$joined) {
        $set('6', 0, $notRun($gaId === null ? $noGroup : ($C === null ? 'the checker could not register a third user' : 'joining did not work (check 4), so the group never became full')));
    } else {
        $C['b']->get($u("group.php?id=$gaId"));
        $r = $C['b']->post($u('group-join.php'), ['id' => (string) $gaId]);
        $msg = gp2_text_has($r->body, 'This study group is full.');
        $inError = in_array('This study group is full.', gp1_error_texts($r->body), true)
            || array_filter(gp1_error_texts($r->body), fn($e) => str_contains($e, 'This study group is full.')) !== [];
        $added = str_contains($members($gaId), $C['name']);
        $fails = [];
        if (!$msg) {
            $fails[] = 'the page after the join POST does not show "This study group is full."'
                . (($errs = gp1_error_texts($r->body)) !== [] ? ' (it shows "' . $errs[0] . '")' : '');
        }
        if ($added) {
            $fails[] = "\"{$C['name']}\" was added to the full group";
        }
        $set('6', $fails === [] ? 2 : 0, 'Joining a full group (capacity 2, owner and one member): ' . implode('; ', $fails));
        if ($msg && !$inError) {
            $advice[] = '"This study group is full." should be inside an element whose class includes "error" (§5.6).';
        }
    }

    // ── 10 · My groups ──
    $say('Checking My groups');
    if ($A === null || $gaId === null) {
        $set('10a', 0, $notRun($noGroup));
    } else {
        $mg = $A['b']->get($u('my-groups.php'));
        $set('10a', $mg->status === 200 && gp2_in_section($mg->body, $ga, 'Groups I own', 'Groups I joined') ? 1 : 0,
            $mg->status !== 200 ? "my-groups.php returned status {$mg->status}" : "\"$ga\" is not listed under \"Groups I own\" for its owner");
    }
    if ($B === null || !$joined) {
        $set('10b', 0, $notRun($B === null ? $noLogin : 'joining did not work (check 4)'));
    } else {
        $mg = $B['b']->get($u('my-groups.php'));
        $set('10b', $mg->status === 200 && gp2_in_section($mg->body, $ga, 'Groups I joined', 'Groups I own') ? 1 : 0,
            $mg->status !== 200 ? "my-groups.php returned status {$mg->status}" : "\"$ga\" is not listed under \"Groups I joined\" for a member who joined it");
    }

    // ── 7 · B (not the owner) tries to edit and delete GA ──
    $say('Checking owner-only edit and delete');
    $forbidden = 'You can only change your own study groups.';
    if ($gaId === null || $B === null) {
        foreach (['7a', '7b', '7c'] as $k) {
            $set($k, 0, $notRun($gaId === null ? $noGroup : $noLogin));
        }
    } else {
        $r = $B['b']->get($u("group-edit.php?id=$gaId"));
        $ok = $r->status === 403 && gp2_text_has($r->body, $forbidden);
        $set('7a', $ok ? 1 : 0, "Not the owner, group-edit.php?id=$gaId returned status {$r->status}"
            . ($r->status === 403 ? ' without the text "' . $forbidden . '"' : ', not 403'));

        $B['b']->get($u('index.php'));          // the token comes from a form B can see (Log out)
        $r = $B['b']->post($u("group-edit.php?id=$gaId"), gp1_group_fields($code, ['title' => "$code hijacked", 'location' => "$code room A", 'capacity' => '2']));
        $h = ($A['b'] ?? $anon)->get($u('index.php'))->body;
        $changed = gp1_row_text($h, "$code hijacked") !== null || gp1_row_text($h, $ga) === null;
        $set('7b', $r->status === 403 && !$changed ? 1 : 0, "Not the owner, a POST to group-edit.php?id=$gaId "
            . ($r->status !== 403 ? "returned status {$r->status}, not 403" : 'gave 403') . ($changed ? ' and the group was changed' : ''));
        if ($changed && gp1_row_text($h, "$code hijacked") !== null) {
            $ga = "$code hijacked";              // keep testing with the group's current title
        }

        $B['b']->get($u('index.php'));
        $r = $B['b']->post($u('group-delete.php'), ['id' => (string) $gaId]);
        $h = ($A['b'] ?? $anon)->get($u('index.php'))->body;
        $stays = gp1_row_text($h, $ga) !== null;
        $set('7c', $r->status === 403 && $stays ? 1 : 0, "Not the owner, a POST to group-delete.php with id=$gaId "
            . ($r->status !== 403 ? "returned status {$r->status}, not 403" : 'gave 403') . (!$stays ? ' and the group was deleted' : ''));
        if (!$stays) {
            $gaId = null;
            $noGroup = 'a user who is not the owner deleted the checker\'s group in check 7, so it no longer exists';
        }
    }

    // ── 5 · B leaves GA ──
    $say('Leaving a group');
    if ($gaId === null || $B === null || !$joined) {
        $set('5', 0, $notRun($gaId === null ? $noGroup : ($B === null ? $noLogin : 'joining did not work (check 4), so there was nothing to leave')));
    } else {
        $gpB = $B['b']->get($u("group.php?id=$gaId"));
        $hasForm = array_filter(gp2_post_forms($gpB->body), fn($f) => str_contains($f['action'], 'group-leave.php')) !== [];
        $r = $B['b']->post($u('group-leave.php'), ['id' => (string) $gaId]);
        $gone = !str_contains($members($gaId), $B['name']);
        $set('5', $gone ? 2 : 0, "After {$B['name']} sent a POST to group-leave.php with id=$gaId, the group page still lists \"{$B['name']}\""
            . ($r->status === 403 ? ' (the leave POST gave 403: is the csrf field in the leave form?)' : ($r->status >= 400 ? " (group-leave.php returned status {$r->status})" : '')));
        if (!$hasForm) {
            $advice[] = 'The group page has no Leave form (a POST form to group-leave.php) for a member who is not the owner (§5.3).';
        }
    }

    // ── 9a · a hidden csrf field in every POST form ──
    $say('Checking the CSRF fields');
    $pages = [
        'register.php' => $new()->get($u('register.php'))->body,
        'login.php'    => $new()->get($u('login.php'))->body,
    ];
    if ($A !== null) {
        $pages['group-create.php'] = $A['b']->get($u('group-create.php'))->body;
        if ($gaId !== null) {
            $pages["group-edit.php?id=$gaId"] = $A['b']->get($u("group-edit.php?id=$gaId"))->body;
        }
        $pages['index.php (logged in)'] = $A['b']->get($u('index.php'))->body;
    }
    if ($groupPageB !== '') {
        $pages["group.php?id=$gaId (logged in)"] = $groupPageB;
    }
    $without = [];
    $notExact = [];
    $count = 0;
    foreach ($pages as $page => $body) {
        foreach (gp2_post_forms($body) as $f) {
            $count++;
            if (!$f['has']) {
                $without[] = "$page (form to {$f['action']})";
            } elseif (!$f['exact']) {
                $notExact[] = implode(', ', $f['names']);
            }
        }
    }
    $set('9a', $count > 0 && $without === [] ? 1 : 0, $count === 0
        ? 'No POST forms were found on the register, login, create, edit, home and group pages'
        : 'POST forms with no hidden csrf field: ' . implode('; ', array_slice(array_unique($without), 0, 6)));
    if ($notExact !== []) {
        $advice[] = 'Name the hidden token field exactly csrf, as in §5.4 (found: ' . implode(' / ', array_unique($notExact)) . ').';
    }

    // ── 9b · create without the token ──
    if ($A === null) {
        $set('9b', 0, $notRun($noLogin));
        $set('9c', 0, $notRun($noLogin));
    } else {
        $nt = "$code no token";
        $A['b']->get($u('group-create.php'));
        $r = $postNoToken($A['b'], $u('group-create.php'), $createFields($nt, '3', "$code room N"));
        $added = gp1_row_text($A['b']->get($u('index.php'))->body, $nt) !== null;
        $set('9b', $r->status === 403 && !$added ? 1 : 0, 'Creating a group without the csrf field '
            . ($r->status !== 403 ? "returned status {$r->status}, not 403" : 'gave 403') . ($added ? ' and the group was added' : ''));
        if ($added && ($ntId = gp2_group_id($A['b']->get($u('index.php'))->body, $nt)) !== null) {
            $A['b']->get($u('index.php'));
            $A['b']->post($u('group-delete.php'), ['id' => (string) $ntId]);     // clean up
        }

        // ── 9c · delete own group GB without the token ──
        if ($gbId === null) {
            $set('9c', 0, $notRun('the checker could not create its second group'));
        } else {
            $A['b']->get($u('index.php'));
            $r = $postNoToken($A['b'], $u('group-delete.php'), ['id' => (string) $gbId]);
            $stays = gp1_row_text($A['b']->get($u('index.php'))->body, $gb) !== null;
            $set('9c', $r->status === 403 && $stays ? 1 : 0, "Deleting the checker's own group without the csrf field "
                . ($r->status !== 403 ? "returned status {$r->status}, not 403" : 'gave 403') . (!$stays ? ' and the group was deleted' : ''));
            if (!$stays) {
                $gbId = null;
            }
        }
    }

    // ── 11 · logged out, a join POST with a valid token is redirected to login.php ──
    $say('Checking a logged-out join');
    $target = $gbId ?? $gaId;
    if ($target === null) {
        $set('11', 0, $notRun($noGroup));
    } else {
        $out = $new();
        $out->get($u('login.php'));
        $r = $out->post($u('group-join.php'), ['id' => (string) $target], false);
        $loc = $r->chain[0][2] ?? null;
        $to = $loc !== null ? preg_replace('/[?#].*$/', '', gp1_resolve_url($u('group-join.php'), $loc)) : null;
        $set('11', $r->status >= 300 && $r->status < 400 && $to === $u('login.php') ? 1 : 0, $loc === null
            ? "Logged out, a POST to group-join.php (with the token from login.php) returned status {$r->status} with no redirect"
            : "Logged out, a POST to group-join.php redirects to $loc, not login.php");
    }

    // ── 8 · the owner edits and deletes GA (and cleans up GB) ──
    $say('Checking the owner can edit and delete');
    if ($A === null || $gaId === null) {
        $set('8', 0, $notRun($noGroup));
    } else {
        $ed = "$code owner edit";
        $A['b']->get($u("group-edit.php?id=$gaId"));
        $r = $A['b']->post($u("group-edit.php?id=$gaId"), gp1_group_fields($code, ['title' => $ed, 'location' => "$code room A", 'capacity' => '3']));
        $h = $A['b']->get($u('index.php'))->body;
        $editOk = gp1_row_text($h, $ed) !== null;
        $now = $editOk ? $ed : $ga;
        $A['b']->get($u('index.php'));
        $A['b']->post($u('group-delete.php'), ['id' => (string) $gaId]);
        $delOk = gp1_row_text($A['b']->get($u('index.php'))->body, $now) === null;
        $fails = [];
        if (!$editOk) {
            $fails[] = "editing its own group did not change the title" . ($r->status === 403 ? ' (403)' : '');
        }
        if (!$delOk) {
            $fails[] = 'deleting its own group did not remove it';
        }
        $set('8', $fails === [] ? 1 : 0, 'The owner: ' . implode('; ', $fails));
    }
    if ($A !== null && $gbId !== null) {
        $A['b']->get($u('index.php'));
        $A['b']->post($u('group-delete.php'), ['id' => (string) $gbId]);   // clean up, not marked
    }

    // ── Not marked: other §5 rules, reported as advice ──
    $nf = $anon->get($u('group.php?id=987654321'));
    if ($nf->status !== 404) {
        $advice[] = "group.php?id=N for a group that does not exist should return status 404 with a \"not found\" message (§5.1); it returned {$nf->status}.";
    }
    if ($A !== null) {
        $nf = $A['b']->get($u('group-edit.php?id=987654321'));
        if ($nf->status !== 404) {
            $advice[] = "group-edit.php?id=N for a group that does not exist should return status 404 (§5.2); it returned {$nf->status}.";
        }
        $mg = $A['b']->get($u('index.php'))->body;
        if (!preg_match('/My groups/i', gp1_text($mg))) {
            $advice[] = 'Every page should have a "My groups" link for a logged-in user (§5.1).';
        }
    }

    // ── AI declaration and Team page (deductions) ──
    $aud = $anon->get($u('aud-phase2.pdf'));
    $audOk = $aud->status === 200 && str_starts_with(ltrim($aud->body), '%PDF-');
    if (!$audOk) {
        $notes[] = $aud->status === 200 ? 'aud-phase2.pdf is not a PDF file' : "aud-phase2.pdf returned status {$aud->status}";
    }
    [$teamOk, $teamWhy, $teamNotes] = gp2_team_check($anon->get($u('team.php')), $expectedTeam);
    $notes = array_merge($notes, $teamNotes);

    $total = array_sum(array_map(fn($p) => $p['mark'], $parts));
    return ['parts' => $parts, 'checklist' => (float) $total, 'aud_ok' => $audOk, 'team_ok' => $teamOk, 'team_reason' => $teamWhy,
        'notes' => $notes, 'status' => $status, 'detail' => ['parts' => $parts, 'code' => $code, 'advice' => $advice]];
}

// The Team page (§5.7 deduction): team number, CRN, every D2L team member with a full name and student ID,
// and one Copy link per member. $expected: the D2L team's student IDs, when known.
function gp2_team_check(Gp1Response $team, ?array $expected): array
{
    $notes = [];
    if ($team->status !== 200) {
        return [false, "team.php returned status {$team->status}", $notes];
    }
    $text = gp1_text($team->body);
    $x = gp1_xpath($team->body);
    $fails = [];
    if (!preg_match('/\bTeam\b[^0-9]{0,15}\d{1,3}\b/i', $text)) {
        $fails[] = 'no team number';
    }
    if (!preg_match('/\b(CRN|Section)\b[^0-9]{0,30}\d{5}\b/i', $text)) {
        $fails[] = 'no section (CRN)';
    }
    preg_match_all('/(?<![\d\/.])\d{9}(?![\d\/.])/', $text, $m);
    $ids = array_values(array_unique($m[0]));
    $stop = ['copy', 'phase', 'video', 'ai', 'declaration', 'declarations', 'link', 'pdf', 'member', 'student', 'id',
        'aud', 'open', 'view', 'https', 'http', 'gblearn', 'com', 'comp', 'assignments', 'project', 'youtube', 'not', 'yet', 'tbd'];
    $named = [];
    foreach ($ids as $id) {
        $rows = $x->query("//*[self::tr or self::li or self::p or self::div or self::section or self::article][contains(normalize-space(.), '$id')]");
        if ($rows->length === 0) {
            continue;
        }
        $clean = preg_replace('#https?://\S+|\S+\.(pdf|php)\b|\d+#i', ' ', gp1_norm($rows->item($rows->length - 1)->textContent));
        preg_match_all('/\p{L}[\p{L}\'’-]+/u', $clean, $w);
        if (count(array_filter($w[0], fn($word) => !in_array(mb_strtolower($word), $stop, true))) >= 2) {
            $named[] = $id;
        }
    }
    $expected = $expected !== null ? array_values(array_unique(array_filter(array_map(fn($i) => preg_replace('/\D/', '', $i), $expected)))) : null;
    $need = $expected !== null && $expected !== [] ? count($expected) : 3;
    if ($expected !== null && $expected !== []) {
        $absent = array_values(array_diff($expected, $ids));
        if ($absent !== []) {
            $fails[] = 'a member of your D2L team is missing (student ID ' . implode(', ', $absent) . ' is not on the page)';
        }
        $unnamed = array_values(array_diff(array_intersect($expected, $ids), $named));
        if ($unnamed !== []) {
            $fails[] = 'no full name beside student ID ' . implode(', ', $unnamed);
        }
    } elseif (count($ids) < 3) {
        $fails[] = count($ids) . ' student ID(s) shown, not three';
    } elseif (count($named) < 3) {
        $fails[] = 'not every student ID has a full name beside it';
    }
    $users = [];
    foreach ($x->query('//a[@href]') as $a) {
        if (preg_match('#^https://([a-z]\d{7})\.gblearn\.com/comp1230/assignments/project/?(index\.php)?$#i', trim($a->getAttribute('href')), $mm)) {
            $users[strtolower($mm[1])] = true;
        }
    }
    if (count($users) < $need) {
        $fails[] = count($users) . " Copy link(s) in the format https://<username>.gblearn.com/comp1230/assignments/project/, not $need";
    }
    $notes[] = 'Team page IDs: ' . ($ids === [] ? 'none' : implode(' ', $ids)) . '; copy links: ' . (implode(' ', array_keys($users)) ?: 'none')
        . ($expected !== null ? '; D2L team: ' . (implode(' ', $expected) ?: 'unknown') : '');
    return [$fails === [], $fails === [] ? '' : 'Team page: ' . implode('; ', $fails), $notes];
}

// ═════════════════════════════════ code scan (flags only) ═════════════════════════════════

function gp2_read_php_files(string $dir): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $path = $f->getPathname();
        if ($f->isFile() && strtolower($f->getExtension()) === 'php' && !str_contains($path, '/vendor/')
            && !in_array(basename($path), ['self-check.php', 'feedback-phase1.html', 'feedback-phase2.html'], true)) {
            $files[substr($path, strlen($dir) + 1)] = (string) file_get_contents($path);
        }
    }
    return $files;
}

// Function name => body, for every function defined in the copy.
function gp2_functions(array $files): array
{
    $out = [];
    foreach ($files as $src) {
        if (!preg_match_all('/function\s+(\w+)\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
            continue;
        }
        foreach ($m[1] as [$name, $off]) {
            $open = strpos($src, '{', $off);
            if ($open === false) {
                continue;
            }
            $depth = 0;
            for ($i = $open, $n = strlen($src); $i < $n; $i++) {
                if ($src[$i] === '{') {
                    $depth++;
                } elseif ($src[$i] === '}' && --$depth === 0) {
                    break;
                }
            }
            $out[strtolower($name)] = substr($src, $open, $i - $open + 1);
        }
    }
    return $out;
}

// The code a page runs: the file itself, the files it includes, and the bodies of the functions it calls (3 levels).
function gp2_context(array $files, array $funcs, string $file, array $skip = []): string
{
    $funcs = array_diff_key($funcs, array_flip($skip));
    if (!isset($files[$file])) {
        return '';
    }
    $seenFiles = [];
    $seenFuncs = [];
    $queue = [$files[$file]];
    $seenFiles[$file] = true;
    $out = '';
    for ($depth = 0; $depth < 4 && $queue !== []; $depth++) {
        $next = [];
        foreach ($queue as $src) {
            $out .= "\n" . $src;
            if (preg_match_all('/\b(?:require|include)(?:_once)?\b[^;]*?[\'"]([^\'"]+\.php)[\'"]/i', $src, $inc)) {
                foreach ($inc[1] as $path) {
                    $rel = ltrim(preg_replace('#^(\./|/)#', '', $path), '/');
                    $rel = isset($files[$rel]) ? $rel : basename($rel);
                    if (isset($files[$rel]) && !isset($seenFiles[$rel])) {
                        $seenFiles[$rel] = true;
                        $next[] = gp2_top_level($files[$rel], $funcs);   // a function counts only if it is called
                    }
                }
            }
            if (preg_match_all('/\b(\w+)\s*\(/', preg_replace('/function\s+\w+\s*\(/i', 'function (', $src), $calls)) {
                foreach (array_unique(array_map('strtolower', $calls[1])) as $fn) {
                    if (isset($funcs[$fn]) && !isset($seenFuncs[$fn])) {
                        $seenFuncs[$fn] = true;
                        $next[] = $funcs[$fn];
                    }
                }
            }
        }
        $queue = $next;
    }
    return $out;
}

// An included file without its function bodies: the code that runs when it is included.
function gp2_top_level(string $src, array $funcs): string
{
    foreach ($funcs as $body) {
        $src = str_replace($body, '{}', $src);
    }
    return $src;
}

// An owner check: owner_id compared with something in PHP, or used as "owner_id = ?" in a query.
function gp2_owner_compare(string $ctx): bool
{
    $ops = '(?:===|!==|==|!=|<>)';
    return (bool) (preg_match("/owner_id['\"]?\s*\]\s*\)?\s*$ops/i", $ctx)
        || preg_match("/$ops\s*(?:\(int\)\s*)?\$\w+\s*\[\s*['\"]owner_id/i", $ctx)
        || preg_match("/\$owner\w*\s*$ops|$ops\s*(?:\(int\)\s*)?\$owner\w*/i", $ctx)
        || preg_match('/owner_id`?\s*=\s*(?:\?|:\w+)/i', $ctx));
}

// Does $src call $fn outside its own definition?
function gp2_calls(string $src, string $fn): bool
{
    $calls = preg_match_all('/(?<![\w$>:])' . preg_quote($fn, '/') . '\s*\(/i', $src);
    $defs = preg_match_all('/function\s+' . preg_quote($fn, '/') . '\s*\(/i', $src);
    return $calls > $defs;
}

function gp2_code_scan(string $dir): array
{
    $flags = ['code_csrf' => [], 'code_owner' => [], 'code_sql' => [], 'code_escape' => []];
    $files = gp2_read_php_files($dir);
    if ($files === []) {
        return array_map(fn() => ['no PHP files found'], $flags);
    }
    $funcs = gp2_functions($files);
    $all = implode("\n", $files);
    $has = fn(string $name) => isset($files[$name]);

    // ── CSRF ──
    if (!preg_match('/random_bytes\s*\(/', $all)) {
        $flags['code_csrf'][] = 'random_bytes() not found';
    } elseif (!preg_match('/bin2hex\s*\(\s*random_bytes\s*\(\s*32\s*\)\s*\)/', $all)) {
        $flags['code_csrf'][] = 'random_bytes() found, but not bin2hex(random_bytes(32))';
    }
    if (!preg_match('/\$_SESSION\s*\[\s*[\'"][^\'"]*csrf[^\'"]*[\'"]\s*\]/i', $all)) {
        $flags['code_csrf'][] = 'the token is not kept in $_SESSION (no $_SESSION[\'csrf\'])';
    }
    if (!preg_match('/hash_equals\s*\(/', $all)) {
        $flags['code_csrf'][] = 'hash_equals() not found — the token must be compared with hash_equals()';
    }
    // The functions that check the token (contain hash_equals), and the pages that handle a POST.
    $checkers = array_keys(array_filter($funcs, fn($b) => str_contains($b, 'hash_equals')));
    $postPages = ['login.php', 'register.php', 'logout.php', 'group-create.php', 'group-edit.php', 'group-delete.php', 'group-join.php', 'group-leave.php'];
    foreach ($postPages as $page) {
        if (!$has($page)) {
            if (in_array($page, ['group-join.php', 'group-leave.php'], true)) {
                $flags['code_owner'][] = "$page not found";
            }
            continue;
        }
        $ctx = gp2_context($files, $funcs, $page);
        $checked = str_contains($ctx, 'hash_equals') && (
            preg_match('/^(?!.*function).*hash_equals/m', $files[$page])
            || array_filter($checkers, fn($c) => gp2_calls($ctx, $c)) !== []);
        if (!$checked) {
            $flags['code_csrf'][] = "$page: no CSRF check found for its POST";
        }
    }

    // ── Owner and member rules ──
    foreach (['group-edit.php', 'group-delete.php'] as $page) {
        if (!$has($page)) {
            $flags['code_owner'][] = "$page not found";
            continue;
        }
        $ctx = gp2_context($files, $funcs, $page, $checkers);    // the CSRF check's own 403 does not count here
        if (!gp2_owner_compare($ctx)) {
            $flags['code_owner'][] = "$page: no check that compares the group's owner_id with the logged-in user";
        }
        if (!preg_match('/\b403\b|HTTP\/1\.[01]\s+403/', $ctx)) {
            $flags['code_owner'][] = "$page: no 403 response found";
        }
    }
    if ($has('group-join.php')) {
        $ctx = gp2_context($files, $funcs, 'group-join.php');
        if (!preg_match('/capacity/i', $ctx)) {
            $flags['code_owner'][] = 'group-join.php: the "full" rule (capacity) is not checked';
        }
        if (!preg_match('/SELECT[^;]*FROM\s+`?memberships|COUNT\s*\(/is', $ctx)) {
            $flags['code_owner'][] = 'group-join.php: no query that reads memberships before joining (already a member? full?)';
        }
    }
    if ($has('group-leave.php')) {
        $ctx = gp2_context($files, $funcs, 'group-leave.php', $checkers);
        if (!gp2_owner_compare($ctx)) {
            $flags['code_owner'][] = 'group-leave.php: no check that the owner cannot leave their own group';
        }
    }

    // ── SQL: Phase 1 rules, plus the places-left query ──
    $p1 = gp1_code_scan($dir);
    foreach ($p1['code_sql'] as $f) {
        $flags['code_sql'][] = $f;
    }
    if ($has('index.php')) {
        $ctx = gp2_context($files, $funcs, 'index.php');
        if (!preg_match('/LEFT\s+(OUTER\s+)?JOIN\s+`?memberships/i', $ctx)) {
            $flags['code_sql'][] = 'index.php: no LEFT JOIN memberships for the places-left count'
                . (preg_match('/JOIN\s+`?memberships/i', $ctx) ? ' (a JOIN memberships was found: an inner JOIN drops groups with no members)' : '');
        }
        if (!preg_match('/COUNT\s*\(/i', $ctx) || !preg_match('/GROUP\s+BY/i', $ctx)) {
            $flags['code_sql'][] = 'index.php: no COUNT(…) … GROUP BY for the places-left count';
        }
        // A query run once per group: prepare/query/execute inside a loop.
        foreach ($files as $name => $src) {
            if (preg_match_all('/\b(foreach|while|for)\s*\(/', $src, $loops, PREG_OFFSET_CAPTURE)) {
                foreach ($loops[0] as [$kw, $off]) {
                    $chunk = substr($src, $off, 900);
                    $end = preg_match('/endforeach|endwhile|endfor/', $chunk, $em, PREG_OFFSET_CAPTURE) ? $em[0][1] : 600;
                    if (preg_match('/->\s*(prepare|query|execute)\s*\(/', substr($chunk, 0, $end), $qm, PREG_OFFSET_CAPTURE)
                        && preg_match('/memberships|COUNT/i', substr($chunk, 0, $end))) {
                        $line = substr_count(substr($src, 0, $off + $qm[0][1]), "\n") + 1;
                        $flags['code_sql'][] = "$name line $line: a query inside a loop — places left must come from one query";
                    }
                }
            }
        }
    }

    // ── Escaping and shared code ──
    // Policy (Phase 1, kept): a printed id (e.g. $g['id']) without htmlspecialchars() still gets the mark.
    $policy = [];
    foreach ($p1['code_escape'] as $f) {
        if (gp2_only_ids($f)) {
            $policy[] = "allowed by policy (id printed): $f";
        } else {
            $flags['code_escape'][] = $f;
        }
    }
    foreach ($p1['code_shared'] as $f) {
        $flags['code_escape'][] = $f;
    }
    $tokenDefs = [];
    foreach ($files as $name => $src) {
        if (preg_match('/function\s+\w*csrf\w*\s*\(/i', $src) || (preg_match('/random_bytes\s*\(/', $src) && preg_match('/\$_SESSION\s*\[\s*[\'"][^\'"]*csrf/i', $src))) {
            $tokenDefs[] = $name;
        }
    }
    if (count($tokenDefs) > 1) {
        $flags['code_escape'][] = 'the token functions are in ' . count($tokenDefs) . ' files (' . implode(', ', $tokenDefs) . ') — copied, not shared?';
    }

    // The source line beside each "file line N" flag, so the marker can decide without opening the file.
    foreach ($flags as $k => $list) {
        $out = [];
        foreach (array_values(array_unique($list)) as $f) {
            if (preg_match('/^(.+?) line (\d+):/', $f, $m) && isset($files[$m[1]]) && !str_contains($f, ' — ')) {
                $src = trim(preg_replace('/\s+/', ' ', explode("\n", $files[$m[1]])[(int) $m[2] - 1] ?? ''));
                if ($src !== '') {
                    $f .= ' — ' . (mb_strlen($src) > 140 ? mb_substr($src, 0, 140) . '…' : $src);
                }
            }
            $out[] = $f;
        }
        $flags[$k] = $out;
    }
    $flags['policy'] = $policy;
    return $flags;
}

// Is every unescaped value printed on this flagged line only an id, e.g. $g['id'] or (int) $id?
function gp2_only_ids(string $flag): bool
{
    $src = str_contains($flag, ' — ') ? substr($flag, strpos($flag, ' — ') + 5) : '';
    if ($src === '' || !preg_match_all('/<\?=\s*(.*?)\s*;?\s*\?>|\becho\s+(.*?);/s', $src, $m, PREG_SET_ORDER)) {
        return false;
    }
    $bad = 0;
    foreach ($m as $x) {
        $expr = trim($x[1] !== '' ? $x[1] : ($x[2] ?? ''));
        if ($expr === '' || !str_contains($expr, '$') || preg_match('/\b(e|h|esc|escape|htmlspecialchars|htmlentities)\s*\(/i', $expr)) {
            continue;
        }
        if (!preg_match('/^(\(int\)\s*)?\$\w*id\w*$|^(\(int\)\s*)?\$\w+\s*\[\s*[\'"]\w*id[\'"]\s*\]$/i', $expr)) {
            $bad++;
        }
    }
    return $bad === 0;
}

// ═════════════════════════════════ the self-check page ═════════════════════════════════
// Everything above this line is the instructor's Phase 2 checker, unchanged. Below: the page you open.

const SC_VERSION = '2026-11-11 02:42';

function sc_h(string|int|float|null $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// The address of this folder, from the request. Only GBLearn sites (or a local test server) are allowed.
function sc_base(): array
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $local = getenv('GP2_SELFCHECK_LOCAL') === '1' && preg_match('/^127\.0\.0\.1:\d+$/', $host);
    if (!$local && !preg_match('/^[a-z0-9-]+\.gblearn\.com$/', $host)) {
        return [null, 'This page only runs on your GBLearn site (https://<username>.gblearn.com/…).'];
    }
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
    return [($local ? 'http' : ($https ? 'https' : 'http')) . "://$host$dir", null];
}

// The site password the browser sent, if PHP can see it.
function sc_auth_from_request(): array
{
    $user = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
    $pass = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');
    if ($user === '' || $pass === '') {
        $hdr = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($hdr, 'basic ') === 0) {
            $dec = (string) base64_decode(substr($hdr, 6), true);
            if (str_contains($dec, ':')) {
                [$user, $pass] = explode(':', $dec, 2);
            }
        }
    }
    return [$user, $pass];
}

function sc_layout(string $body): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>Phase 2 self-check</title><style>'
        . 'body{font-family:system-ui,sans-serif;max-width:920px;margin:2rem auto;padding:0 1rem;color:#222;background:#fff;line-height:1.45}'
        . 'h1{color:#003E73;margin-bottom:.2rem}h2{color:#003E73;border-bottom:2px solid #F8C215;padding-bottom:.15rem;margin-top:1.6rem}'
        . 'table{border-collapse:collapse;width:100%;margin:.5rem 0 1rem}th,td{border:1px solid #ccc;padding:.4rem .5rem;text-align:left;vertical-align:top}'
        . 'th{background:#003E73;color:#fff}td.m,th.m{white-space:nowrap;text-align:right}tr.lost td{background:#fff4f4}tr.ok td.m{color:#126b2e;font-weight:600}'
        . '.why{color:#a00;font-size:.92em;margin-top:.2rem}.box{border:1px solid #ccc;border-left:6px solid #003E73;padding:.6rem .9rem;margin:1rem 0;background:#f7f9fc}'
        . '.warn{border-left-color:#c62828;background:#fff6f5}.good{border-left-color:#2e7d32;background:#f3faf4}.big{font-size:1.25rem;font-weight:700}'
        . 'label{display:block;margin:.5rem 0}input[type=text],input[type=password]{padding:.35rem;width:16rem;max-width:100%}'
        . 'button{background:#003E73;color:#fff;border:0;padding:.55rem 1.1rem;border-radius:4px;font-size:1rem;cursor:pointer}'
        . 'code{color:#003E73;font-weight:600}.small{color:#555;font-size:.9em}ul.flags{margin:.3rem 0 .3rem 1.1rem;padding:0}ul.flags li{margin:.15rem 0;word-break:break-word}'
        . '</style></head><body>' . $body . '</body></html>';
}

function sc_form(string $user, bool $needPass, string $error = ''): string
{
    $err = $error === '' ? '' : '<div class="box warn">' . sc_h($error) . '</div>';
    $fields = $needPass
        ? '<p>PHP cannot see the site password your browser used, so type it here. It is used only for this run and is not saved.</p>'
          . '<label>Site username <input type="text" name="sc_user" value="' . sc_h($user) . '" autocomplete="username"></label>'
          . '<label>Site password <input type="password" name="sc_pass" autocomplete="current-password"></label>'
        : '<p>The page will use the site login your browser already sent.</p>';
    return <<<HTML
<h1>Group Project — Phase 2 self-check</h1>
<p class="small">Version {$GLOBALS['scVersion']}</p>
<div class="box">
<p>This page runs <strong>the same checklist the instructor's checker runs</strong> (brief §5.7) on <strong>this copy</strong>, and reads
your code for the things the marker will look at. It takes about a minute.</p>
<ul>
<li>It logs in as <code>tester1</code> and <code>tester2</code>, registers three <code>chk…</code> users, and creates, joins, leaves, edits
and deletes only its own <code>chk…</code> groups, then deletes them. The <code>chk…</code> users stay in your <code>users</code> table; that is fine.</li>
<li>The marks it shows are a <strong>preview</strong>. Your Phase 2 mark comes from the instructor's run after the due date.</li>
<li>Delete <code>self-check.php</code> before you submit, or leave it: it is not marked either way.</li>
</ul>
</div>
{$err}
<form method="post">
{$fields}
<p><button type="submit" name="sc_run" value="1">Run the self-check</button></p>
</form>
HTML;
}

function sc_results(string $base, array $r, array $scan, array $where): string
{
    $out = '<h1>Group Project — Phase 2 self-check</h1><p class="small">Version ' . sc_h(SC_VERSION) . ' · checked ' . sc_h(date('Y-m-d H:i'))
        . ' · copy: ' . sc_h($base) . '</p>';
    foreach ($where as $w) {
        $out .= '<div class="box warn">' . $w . '</div>';
    }
    $total = gp1_fmt($r['checklist']);
    $cls = $r['checklist'] >= GP2_CHECKLIST_MAX ? 'good' : 'warn';
    $out .= '<div class="box ' . $cls . '"><span class="big">Checklist preview: ' . sc_h($total) . ' / 22</span><br>'
        . ($r['checklist'] >= GP2_CHECKLIST_MAX ? 'Every check passed on this copy.' : 'Fix the rows in red, then run the self-check again.') . '</div>';

    $out .= '<h2>Checklist (22 marks)</h2><table><tr><th>#</th><th>Check</th><th class="m">Mark</th></tr>';
    foreach (GP2_CHECKS as $n => [$label, $parts]) {
        foreach ($parts as [$key, $text, $max]) {
            $p = $r['parts'][$key] ?? ['mark' => 0, 'reason' => 'Not run'];
            $ok = (float) $p['mark'] >= $max;
            $out .= '<tr class="' . ($ok ? 'ok' : 'lost') . '"><td>' . sc_h($n) . '</td><td>' . sc_h($text)
                . ($ok || ($p['reason'] ?? '') === '' ? '' : '<div class="why">' . sc_h($p['reason']) . '</div>')
                . '</td><td class="m">' . sc_h(gp1_fmt((float) $p['mark'])) . ' / ' . sc_h(gp1_fmt($max)) . '</td></tr>';
        }
    }
    $out .= '</table>';

    $out .= '<h2>Deductions</h2><table><tr><th>Item</th><th class="m">Result</th></tr>'
        . '<tr class="' . ($r['aud_ok'] ? 'ok' : 'lost') . '"><td><code>aud-phase2.pdf</code> in this folder and opens as a PDF'
        . ($r['aud_ok'] ? '' : '<div class="why">Missing or not a PDF: −3 when marked</div>') . '</td><td class="m">' . ($r['aud_ok'] ? 'OK' : '−3') . '</td></tr>'
        . '<tr class="' . ($r['team_ok'] ? 'ok' : 'lost') . '"><td><code>team.php</code>: team number, section (CRN), all three members with full name, student ID and Copy link'
        . ($r['team_ok'] ? '' : '<div class="why">' . sc_h($r['team_reason']) . ' — −2 when marked</div>')
        . '<div class="small">The marker also checks that the student IDs are exactly the members of your team in D2L Groups.</div></td><td class="m">'
        . ($r['team_ok'] ? 'OK' : '−2') . '</td></tr></table>';

    $out .= '<h2>Code (8 marks): what the marker will look at</h2><p class="small">The marker reads your code and decides these marks. '
        . 'A line listed here is not a lost mark yet: it is where the marker will look first.</p><table><tr><th>Criterion</th><th class="m">Found</th></tr>';
    foreach (GP2_CODE as $k => $text) {
        $flags = $scan[$k] ?? [];
        $out .= '<tr class="' . ($flags === [] ? 'ok' : 'lost') . '"><td>' . sc_h($text)
            . ($flags === [] ? '' : '<ul class="flags why">' . implode('', array_map(fn($f) => '<li>' . sc_h($f) . '</li>', array_slice($flags, 0, 12))) . '</ul>')
            . '</td><td class="m">' . ($flags === [] ? 'Nothing found' : count($flags) . ' to check') . '</td></tr>';
    }
    $out .= '</table>';

    $advice = $r['detail']['advice'] ?? [];
    if ($advice !== []) {
        $out .= '<h2>Not marked, but required by the brief</h2><ul>' . implode('', array_map(fn($a) => '<li>' . sc_h($a) . '</li>', $advice)) . '</ul>';
    }
    $notes = array_values(array_filter($r['notes'] ?? [], fn($n) => !str_starts_with($n, 'Team page IDs')));
    if ($notes !== []) {
        $out .= '<h2>Notes</h2><ul>' . implode('', array_map(fn($n) => '<li>' . sc_h($n) . '</li>', $notes)) . '</ul>';
    }
    $out .= '<h2>Before you submit</h2><ul>'
        . '<li>Submit in D2L, folder <strong>Group Project — Phase 2</strong>, with <strong>your own</strong> copy\'s address (brief §5.8).</li>'
        . '<li>The two sample groups must keep only their owner as a member.</li>'
        . '<li>Do not change your files, database or cPanel settings after you submit, until the instructor announces that checking is finished.</li></ul>'
        . '<form method="post"><p><button type="submit" name="sc_again" value="1">Run it again</button></p></form>';
    return $out;
}

// ─────────────────────────────── run ───────────────────────────────
date_default_timezone_set('America/Toronto');
$GLOBALS['scVersion'] = SC_VERSION;
$missingExt = array_values(array_filter(['curl', 'dom', 'mbstring', 'tokenizer'], fn($e) => !extension_loaded($e)));
if ($missingExt !== []) {
    sc_layout('<h1>Phase 2 self-check</h1><div class="box warn">This PHP is missing: ' . sc_h(implode(', ', $missingExt))
        . '. In cPanel, set your PHP version to 8.1 (see "GBLearn PHP version" in D2L Start Here), then open this page again.</div>');
    exit;
}
[$base, $baseError] = sc_base();
if ($base === null) {
    sc_layout('<h1>Phase 2 self-check</h1><div class="box warn">' . sc_h($baseError) . '</div>');
    exit;
}
[$authUser, $authPass] = sc_auth_from_request();
$needPass = $authPass === '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || (!isset($_POST['sc_run']) && !isset($_POST['sc_again']))) {
    sc_layout(sc_form($authUser, $needPass));
    exit;
}
if ($needPass) {
    $authUser = trim((string) ($_POST['sc_user'] ?? ''));
    $authPass = (string) ($_POST['sc_pass'] ?? '');
    if (isset($_POST['sc_again']) || $authUser === '' || $authPass === '') {
        sc_layout(sc_form($authUser, true, isset($_POST['sc_again']) ? '' : 'Type your site username and password.'));
        exit;
    }
}
@set_time_limit(300);
ignore_user_abort(true);
$auth = "$authUser:$authPass";

// Can the server reach this site by its name? If not, connect to this machine directly.
$resolve = null;
$probe = (new Gp1Browser($auth, 15, null))->get($base . 'index.php');
if ($probe->status === 0) {
    $host = (string) parse_url($base, PHP_URL_HOST);
    $port = parse_url($base, PHP_URL_PORT) ?? (str_starts_with($base, 'https') ? 443 : 80);
    foreach (array_unique(array_filter([$_SERVER['SERVER_ADDR'] ?? null, '127.0.0.1'])) as $ip) {
        $try = (new Gp1Browser($auth, 15, "$host:$port:$ip"))->get($base . 'index.php');
        if ($try->status !== 0) {
            $resolve = "$host:$port:$ip";
            $probe = $try;
            break;
        }
    }
}
if ($probe->status === 0) {
    sc_layout(sc_form($authUser, $needPass, 'The server could not open your site: ' . $probe->error));
    exit;
}
if ($probe->status === 401) {
    sc_layout(sc_form($authUser, true, 'Your site did not accept that username and password. Use the login your browser asks for when you open your site.'));
    exit;
}

$where = [];
$dir = str_replace('\\', '/', __DIR__);
if (!preg_match('#/public_html/comp1230/assignments/project$#', $dir) && getenv('GP2_SELFCHECK_LOCAL') !== '1') {
    $where[] = '<strong>This copy is not at the required address.</strong> It must be in <code>public_html/comp1230/assignments/project/</code> '
        . '(brief §5.0). The checker only opens that address, so a copy anywhere else earns no marks.';
}
if (!is_file(__DIR__ . '/db.php')) {
    $where[] = '<code>db.php</code> is not in this folder.';
}

$r = gp2_run_checks($base, $auth, 20, $resolve, null);
$scan = gp2_code_scan(__DIR__);
unset($scan['policy']);
sc_layout(sc_results($base, $r, $scan, $where));
