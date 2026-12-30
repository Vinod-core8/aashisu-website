<?php
/* Aashisu Group website: emails enquiries from the forms. */
const TO   = 'connect@aashisu.com';
const FROM = 'website@core8media.com';   /* an address this MilesWeb server is allowed to send as */

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
function done(int $code, bool $ok): void { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }
function clean($v, int $max): string {
    $v = is_string($v) ? $v : '';
    $v = preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r", '', $v)) ?? '';
    return trim(mb_substr($v, 0, $max));
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') done(405, false);
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && strcasecmp(parse_url($origin, PHP_URL_HOST) ?: '', explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]) !== 0) done(403, false);
if (!empty($_POST['website'])) done(200, true);          /* hidden field: only bots fill it */

/* at most 6 enquiries per visitor in 10 minutes */
$log = sys_get_temp_dir() . '/aashisu_' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
$hits = array_filter(explode(',', (string) @file_get_contents($log)), fn($t) => (int) $t > time() - 600);
if (count($hits) >= 6) done(429, false);
$hits[] = time(); @file_put_contents($log, implode(',', $hits), LOCK_EX);

$lines = [];
foreach (array_slice($_POST, 0, 15, true) as $k => $v) {
    if ($k[0] === '_' || $k === 'website') continue;
    $v = clean($v, 3000); if ($v !== '') $lines[] = str_replace("\n", ' ', clean((string) $k, 40)) . ': ' . $v;
}
$name = clean($_POST['Name'] ?? '', 100); $phone = clean($_POST['Phone'] ?? '', 40); $email = clean($_POST['Email'] ?? '', 150);
$okMail = (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
if ($name === '' || (strlen(preg_replace('/\D/', '', $phone)) < 8 && !$okMail)) done(422, false);

$subject = str_replace("\n", ' ', clean($_POST['_page'] ?? '', 120)) ?: 'Website enquiry';
$subject .= ' - ' . str_replace("\n", ' ', $name);
$body = implode("\n", $lines) . "\n\nSent from aashisu.com on " . (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('d M Y, h:i A') . " IST\n";

/* Aashisu's own Google Sheet, when it is set up. The address and key live outside the website folder. */
$cfg = @include dirname(__DIR__) . '/aashisu-private/leads.php';
if (is_array($cfg) && !empty($cfg['url'])) {
    $row = ['key' => $cfg['key'], 'form' => clean($_POST['_page'] ?? '', 120), 'name' => $name, 'phone' => $phone, 'email' => $okMail ? $email : '',
            'about' => clean($_POST['Business'] ?? $_POST['About'] ?? $_POST['Event'] ?? $_POST['Type'] ?? '', 120), 'text' => implode("\n", $lines), 'page' => clean($_SERVER['HTTP_REFERER'] ?? '', 200)];
    $c = curl_init($cfg['url']);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($row, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 20]);
    $r = json_decode((string) curl_exec($c), true); curl_close($c);
    if (!empty($r['ok'])) done(200, true);
    /* sheet not reachable: fall through to the plain email so the enquiry is not lost */
}
$head = ['From' => 'Aashisu website <' . FROM . '>', 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=utf-8', 'Content-Transfer-Encoding' => '8bit'];
if ($okMail) $head['Reply-To'] = $email;
$sent = mail(TO, mb_encode_mimeheader($subject, 'UTF-8'), $body, $head, '-f' . FROM);
done($sent ? 200 : 500, $sent);
