<?php
// =====================================================
// APNA KAROBAR - SERVER-SIDE WEBP IMAGE UPLOADER
// =====================================================

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

function uploadError(string $message, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    uploadError('POST request required', 405);
}

$source = false;
$tmpFileToClean = null;

// Case 1: Standard multipart file upload
if (isset($_FILES['image']) && is_array($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    $file = $_FILES['image'];
    $maxBytes = 15 * 1024 * 1024;
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        uploadError('Image must be smaller than 15 MB');
    }
    $tmp = $file['tmp_name'];
    $info = @getimagesize($tmp);
    if (!$info || empty($info['mime'])) {
        uploadError('Only valid image files are allowed');
    }
    $mime = strtolower($info['mime']);
    switch ($mime) {
        case 'image/jpeg': $source = @imagecreatefromjpeg($tmp); break;
        case 'image/png':  $source = @imagecreatefrompng($tmp); break;
        case 'image/gif':  $source = @imagecreatefromgif($tmp); break;
        case 'image/webp': $source = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false; break;
        default: $source = false;
    }
} else {
    // Case 2: Base64 string in JSON payload or POST field
    $rawInput = file_get_contents('php://input');
    $jsonData = json_decode($rawInput, true) ?? [];
    $rawImage = $jsonData['image'] ?? ($_POST['image'] ?? '');
    
    if (!empty($rawImage) && is_string($rawImage)) {
        if (preg_match('/^data:image\/(\w+);base64,/', $rawImage, $type)) {
            $data = substr($rawImage, strpos($rawImage, ',') + 1);
            $decoded = base64_decode($data);
            if ($decoded !== false && strlen($decoded) > 0) {
                $source = @imagecreatefromstring($decoded);
            }
        } else {
            $decoded = @base64_decode($rawImage);
            if ($decoded !== false && strlen($decoded) > 0) {
                $source = @imagecreatefromstring($decoded);
            }
        }
    }
}

if (!$source) {
    uploadError('Could not read or parse the uploaded image', 422);
}

$width = imagesx($source);
$height = imagesy($source);
$maxDimension = 1600;
$scale = min(1, $maxDimension / max($width, $height));
$newWidth = max(1, (int)round($width * $scale));
$newHeight = max(1, (int)round($height * $scale));

$canvas = imagecreatetruecolor($newWidth, $newHeight);
imagealphablending($canvas, false);
imagesavealpha($canvas, true);
$transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
imagefilledrectangle($canvas, 0, 0, $newWidth, $newHeight, $transparent);
imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

$relativeDir = '/assets/uploads';
$uploadDir = dirname(__DIR__) . $relativeDir;
if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0777, true)) {
    imagedestroy($source);
    imagedestroy($canvas);
    uploadError('Could not create the assets upload directory', 500);
}
@chmod($uploadDir, 0777);

$useWebp = function_exists('imagewebp');
$ext = $useWebp ? '.webp' : '.jpg';
$name = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . $ext;
$target = $uploadDir . '/' . $name;

if ($useWebp) {
    $saved = @imagewebp($canvas, $target, 82);
} else {
    $saved = @imagejpeg($canvas, $target, 85);
}

if (!$saved) {
    imagedestroy($source);
    imagedestroy($canvas);
    uploadError('Could not save the uploaded image', 500);
}

@chmod($target, 0644);
imagedestroy($source);
imagedestroy($canvas);

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
    || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
$scheme = $isHttps ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? '';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/api/upload_image.php');
$rootPath = preg_replace('#/api/upload_image\.php$#', '', $scriptName);
$rootPath = rtrim((string)$rootPath, '/');
$cleanRel = 'assets/uploads/' . $name;
$url = $scheme . '://' . $host . ($rootPath !== '' ? $rootPath : '') . '/' . $cleanRel;

echo json_encode([
    'status' => 'success',
    'url' => $url,
    'path' => $cleanRel,
    'relativeUrl' => $cleanRel,
    'filename' => $name
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
