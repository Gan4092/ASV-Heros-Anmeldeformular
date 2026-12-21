<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'none'; form-action 'self'");
session_name('ASVForm');
session_start(['cookie_httponly'=>true,'cookie_secure'=>true,'cookie_samesite'=>'Strict','use_strict_mode'=>true]);
$_SESSION['token'] ??= bin2hex(random_bytes(32));

function result(int $code, string $message): never {
    http_response_code($code);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message);
}

// Only the raster image is supplied by the browser. Build all PDF objects here.
function createPdf(string $jpeg): string {
    $hex = bin2hex($jpeg).'>';
    $draw = 'q 595.2 0 0 841.44 0 0 cm /F Do Q';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.2 841.44] /Resources << /XObject << /F 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /XObject /Subtype /Image /Width 2334 /Height 3300 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter [/ASCIIHexDecode /DCTDecode] /Length '.strlen($hex)." >>\nstream\n".$hex."\nendstream",
        '<< /Length '.strlen($draw)." >>\nstream\n".$draw."\nendstream"
    ];
    $pdf = "%PDF-1.4\n";
    $xref = "xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($i+1)." 0 obj\n".$object."\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF";
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals($_SESSION['token'], $_SERVER['HTTP_X_ASV_TOKEN'] ?? ''))
        result(403,'Sitzung abgelaufen. Bitte zuerst die PDF speichern und anschließend die Seite neu laden.');
    if (time() < ($_SESSION['next'] ?? 0)) result(429,'Bitte eine Minute warten.');
    if (($_SERVER['CONTENT_TYPE'] ?? '') !== 'image/jpeg' || ($_SERVER['CONTENT_LENGTH'] ?? 0)>3145728)
        result(400,'Ungültiges Bildformat oder Datei zu groß.');
    $image = file_get_contents('php://input',false,null,0,3145729);
    $info = $image ? @getimagesizefromstring($image) : false;
    if (!$info || $info[0]!==2334 || $info[1]!==3300 || $info[2]!==IMAGETYPE_JPEG || strlen($image)>3145728)
        result(400,'Das Formularbild konnte nicht gelesen werden.');
    $_SESSION['next'] = time()+60;
    $boundary = 'asv'.bin2hex(random_bytes(16));
    $headers = ['From'=>'ASV Heros <info@asv-heros.de>', 'MIME-Version'=>'1.0',
        'Content-Type'=>'multipart/mixed; boundary="'.$boundary.'"'];
    $body = implode("\r\n",[
        "--$boundary",'Content-Type: text/plain; charset=UTF-8','',
        'Ein Mitgliedsantrag wurde online eingereicht. Bitte den PDF-Anhang prüfen.',
        "--$boundary",'Content-Type: application/pdf','Content-Disposition: attachment; filename="Mitgliedsantrag.pdf"',
        'Content-Transfer-Encoding: base64','',chunk_split(base64_encode(createPdf($image))),"--$boundary--",''
    ]);
    if (!function_exists('mail') || !@mail('info@asv-heros.de','Mitgliedsantrag ASV Heros',$body,$headers))
        result(503,'Mailversand nicht verfügbar. Bitte die PDF herunterladen und selbst an info@asv-heros.de senden.');
    $_SESSION['token'] = bin2hex(random_bytes(32));
    result(200,'Der Mailserver hat den Antrag zum Versand angenommen. Sie können Ihre PDF jetzt speichern.');
}
result(200, $_SESSION['token']);
