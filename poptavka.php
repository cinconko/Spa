<?php
// Receives the enquiry from the contact form on index.html and e-mails it.
// Nothing is stored on the server; the recipient is fixed, so it cannot send mail elsewhere.

const TO   = 'info@spaaquarelax.cz';
const FROM = 'info@servisvirivychvan.cz';  // must be an address on this hosting's own domain
const CALL = ' Zavolejte prosím na 777 267 377.';
const SERVICES = [
    'Servis nebo oprava vířivky', 'Servis nebo oprava bazénu', 'Zazimování nebo odzimování',
    'Technologie vody', 'Stavba na klíč', 'Zemní a výkopové práce', 'Servisní smlouva pro firmu',
];

function finish(int $code, string $message): void {
    http_response_code($code);
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $ok = $code === 200;
    if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="cs"><meta name="viewport" content="width=device-width"><title>Poptávka</title><p>'
            . htmlspecialchars($message) . '</p><p><a href="./#kontakt">Zpět</a></p></html>';
    }
    exit;
}

// Text cut to $max characters. Control characters go; line breaks stay only when $lines is set.
function field(string $name, int $max, bool $lines = false): string {
    $v = $_POST[$name] ?? '';
    if (!is_string($v) || !preg_match('//u', $v)) return '';
    $v = str_replace(["\r\n", "\r"], "\n", $v);
    $v = $lines ? preg_replace('/[^\P{C}\n]+/u', ' ', $v) : preg_replace('/[\p{C}\s]+/u', ' ', $v);
    $v = trim($lines ? preg_replace("/\n{3,}/", "\n\n", $v) : $v);
    return preg_match('/^.{0,' . $max . '}/us', $v, $m) ? $m[0] : '';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    finish(405, 'Použijte prosím formulář na stránce.');
}
// Only our own page may post here.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')) {
    finish(403, 'Poptávku se nepodařilo odeslat.' . CALL);
}
// Hidden field that only bots fill in: pretend it worked.
if (field('web', 200) !== '') finish(200, 'Děkujeme, poptávka je odeslaná.');

$name = field('name', 100); $tel = field('tel', 30); $service = field('service', 100); $msg = field('message', 4000, true);
if (strlen(preg_replace('/\D/', '', $tel)) < 9) finish(422, 'Zadejte prosím telefon, ať se vám můžeme ozvat.');
if (field('consent', 5) === '') finish(422, 'Potvrďte prosím souhlas se zpracováním údajů.');
if (!in_array($service, SERVICES, true)) $service = 'Neuvedeno';

$text = "Nová poptávka z webu\r\n\r\n"
    . 'Jméno: ' . ($name !== '' ? $name : '-') . "\r\nTelefon: $tel\r\nCo potřebuje: $service\r\n\r\n"
    . "Popis:\r\n" . ($msg !== '' ? str_replace("\n", "\r\n", $msg) : '-') . "\r\n";
$headers = [
    'From' => 'Web Spa aqua relax <' . FROM . '>',
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=utf-8',
    'Content-Transfer-Encoding' => 'base64',
];
$subject = '=?UTF-8?B?' . base64_encode("Poptávka: $service") . '?=';
$sent = mail(TO, $subject, chunk_split(base64_encode($text)), $headers, '-f' . FROM);
if (!$sent) finish(500, 'Poptávku se nepodařilo odeslat.' . CALL);
finish(200, 'Děkujeme, poptávka je odeslaná. Ozveme se do 24 hodin.');
