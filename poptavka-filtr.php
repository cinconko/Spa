<?php
// Receives the filter enquiry from filtr.html and e-mails it, photo attached.
// Nothing is stored on the server; the recipient is fixed, so it cannot send mail elsewhere.

const TO   = 'info@spaaquarelax.cz';
const FROM = 'info@servisvirivychvan.cz';  // must be an address on this hosting's own domain
const MAX_PHOTO = 8 * 1024 * 1024;
const CALL = ' Zavolejte prosím na 777 267 377.';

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
        echo '<!doctype html><html lang="cs"><meta name="viewport" content="width=device-width"><title>Poptávka filtru</title><p>'
            . htmlspecialchars($message) . '</p><p><a href="filtr.html#objednat">Zpět</a></p></html>';
    }
    exit;
}

// One trimmed line of text, cut to $max characters.
function field(string $name, int $max): string {
    $v = $_POST[$name] ?? '';
    if (!is_string($v) || !preg_match('//u', $v)) return '';
    $v = trim(preg_replace('/[\p{C}\s]+/u', ' ', $v));
    return preg_match('/^.{0,' . $max . '}/u', $v, $m) ? $m[0] : '';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    finish(405, 'Použijte prosím formulář na stránce filtru.');
}
// Only our own page may post here.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')) {
    finish(403, 'Poptávku se nepodařilo odeslat.' . CALL);
}
// PHP drops the whole form when the upload is over the server's limit.
if (!$_POST) finish(413, 'Fotka je příliš velká. Zkuste prosím menší.');
// Hidden field that only bots fill in: pretend it worked.
if (field('web', 200) !== '') finish(200, 'Děkujeme, poptávka je odeslaná.');

$spa = field('spa', 200); $size = field('size', 200); $name = field('name', 100); $tel = field('tel', 30);
if ($spa === '' || $size === '') finish(422, 'Doplňte prosím typ vířivky a rozměry filtru.');
if (strlen(preg_replace('/\D/', '', $tel)) < 9) finish(422, 'Zadejte prosím telefon, ať se vám můžeme ozvat.');
if (field('consent', 5) === '') finish(422, 'Potvrďte prosím souhlas se zpracováním údajů.');

$photo = $_FILES['photo'] ?? null;
$error = is_array($photo) && is_int($photo['error'] ?? null) ? $photo['error'] : UPLOAD_ERR_NO_FILE;
if ($error === UPLOAD_ERR_NO_FILE) finish(422, 'Přidejte prosím fotku filtru.');
if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || ($error === UPLOAD_ERR_OK && $photo['size'] > MAX_PHOTO)) {
    finish(413, 'Fotka je příliš velká. Zkuste prosím menší.');
}
if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($photo['tmp_name'])) finish(500, 'Fotku se nepodařilo nahrát.' . CALL);
// The type comes from the file's content, never from its name.
$types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
$info = @getimagesize($photo['tmp_name']);
$mime = $info['mime'] ?? '';
if (!isset($types[$mime])) finish(422, 'Fotka musí být ve formátu JPG, PNG nebo WebP.');

$text = "Nová poptávka filtru z webu\r\n\r\n"
    . "Typ vířivky: $spa\r\nRozměry filtru: $size\r\n\r\n"
    . 'Jméno: ' . ($name !== '' ? $name : '-') . "\r\nTelefon: $tel\r\n\r\nFotka filtru je v příloze.\r\n";
$b = 'filtr-' . bin2hex(random_bytes(12));
$body = "--$b\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
    . chunk_split(base64_encode($text))
    . "--$b\r\nContent-Type: $mime\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"filtr.{$types[$mime]}\"\r\n\r\n"
    . chunk_split(base64_encode(file_get_contents($photo['tmp_name'])))
    . "--$b--\r\n";
$headers = [
    'From' => 'Web Spa aqua relax <' . FROM . '>',
    'MIME-Version' => '1.0',
    'Content-Type' => "multipart/mixed; boundary=\"$b\"",
];
$sent = mail(TO, '=?UTF-8?B?' . base64_encode('Poptávka filtru z webu') . '?=', $body, $headers, '-f' . FROM);
if (!$sent) finish(500, 'Poptávku se nepodařilo odeslat.' . CALL);
finish(200, 'Děkujeme, poptávka je odeslaná. Ozveme se vám s cenou a termínem.');
