<?php
header("Content-Type: application/json; charset=utf-8");
mysqli_report(MYSQLI_REPORT_OFF);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "error" => "Gunakan mode Web-01 Live dari halaman kamera."]);
    exit;
}

$image = trim((string)($_POST["image"] ?? ""));
if ($image === "") {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "Frame kamera belum diterima."]);
    exit;
}

if (preg_match('/^data:image\/jpeg;base64,/', $image)) {
    $image = preg_replace('/^data:image\/jpeg;base64,/', '', $image);
} elseif (preg_match('/^data:image\/png;base64,/', $image)) {
    $image = preg_replace('/^data:image\/png;base64,/', '', $image);
} else {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "Format frame kamera tidak valid."]);
    exit;
}

$bytes = base64_decode($image, true);
if ($bytes === false || strlen($bytes) < 100) {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "Frame kamera tidak bisa dibaca."]);
    exit;
}

$uploadDir = __DIR__ . DIRECTORY_SEPARATOR . "uploads";
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$filename = "web01_capture_" . date("Ymd_His") . ".jpg";
$relativePath = "uploads/" . $filename;
$localPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

if (file_put_contents($localPath, $bytes) === false) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Gagal menyimpan frame Web-01."]);
    exit;
}

$conn = new mysqli("localhost", "root", "", "smart_waste");
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Koneksi database gagal."]);
    exit;
}

$conn->set_charset("utf8mb4");
$conn->query("ALTER TABLE monitoring ADD COLUMN IF NOT EXISTS deteksi_sampah VARCHAR(20) NULL");
$stmt = $conn->prepare("INSERT INTO monitoring (visual, waktu) VALUES (?, NOW())");
if (!$stmt) {
    $conn->close();
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Data frame belum bisa disimpan."]);
    exit;
}

$stmt->bind_param("s", $relativePath);
$stmt->execute();
$rowId = $stmt->insert_id;
$stmt->close();
$conn->close();

echo json_encode([
    "ok" => true,
    "id" => $rowId,
    "visual" => $relativePath,
    "url" => $relativePath,
    "message" => "Frame Web-01 berhasil disimpan.",
]);
