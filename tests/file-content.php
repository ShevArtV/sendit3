<?php
/**
 * Содержимое загруженного файла соответствует расширению.
 * Запуск: php tests/file-content.php
 */

require_once __DIR__ . '/../core/components/sendit/src/Upload/FileContent.php';

use SendIt\Upload\FileContent;

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
}

$allowed = [
    ['image/jpeg', 'jpg'], ['image/png', 'jpg'], ['image/webp', 'png'], ['application/octet-stream', 'heic'],
    ['application/pdf', 'pdf'], ['application/zip', 'docx'], ['application/x-ole-storage', 'xls'],
    ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsx'],
    ['video/quicktime', 'mov'], ['text/plain', 'txt'], ['text/csv', 'csv'], ['application/x-dwg', 'dwg'],
];
foreach ($allowed as [$mime, $ext]) {
    check(FileContent::allowed($mime, $ext), "$mime допустим для .$ext");
}
$denied = [
    ['text/plain', 'jpg'], ['text/html', 'pdf'], ['image/svg+xml', 'png'], ['text/x-php', 'txt'],
    ['text/html', 'txt'], ['application/pdf', 'jpg'], ['application/x-dosexec', 'zip'], ['application/x-executable', 'dat'],
];
foreach ($denied as [$mime, $ext]) {
    check(!FileContent::allowed($mime, $ext), "$mime недопустим для .$ext");
}

$file = tempnam(sys_get_temp_dir(), 'si');
file_put_contents($file, base64_decode('R0lGODlhAQABAAAAACw='));
check(FileContent::matches($file, 'GIF') === true, 'Настоящая картинка принимается.');
file_put_contents($file, "%PDF-1.4\n");
check(FileContent::matches($file, 'pdf') === true, 'PDF принимается.');
check(FileContent::matches($file, 'jpg') === false, 'PDF под видом картинки отклоняется.');
file_put_contents($file, "имя;телефон\n");
check(FileContent::matches($file, 'csv') === true, 'Текстовый файл принимается.');
unlink($file);

echo "OK file-content\n";
