<?php
header("Content-Type: application/json; charset=utf-8");
mysqli_report(MYSQLI_REPORT_OFF);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "error" => "Gunakan tombol delete dari halaman kamera."]);
    exit;
}

$id = trim((string)($_POST["id"] ?? ""));
if ($id === "" || !ctype_digit($id)) {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "ID data tidak valid."]);
    exit;
}

function clean_local_path($path) {
    $path = trim((string)$path);
    $path = str_replace(["\\", "\0"], ["/", ""], $path);
    $path = preg_replace("#/+#", "/", $path);
    $path = ltrim($path, "/");

    if ($path === "" || stripos($path, "tidak ada foto") !== false || strpos($path, "..") !== false) {
        return "";
    }

    return $path;
}

function delete_photo_file($visual) {
    $path = clean_local_path($visual);
    if ($path === "") {
        return false;
    }

    $baseDir = realpath(__DIR__);
    $local = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $path));

    if (!$baseDir || !$local || strpos($local, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($local)) {
        return false;
    }

    return unlink($local);
}

$conn = new mysqli("localhost", "root", "", "smart_waste");
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Koneksi database gagal."]);
    exit;
}

$conn->set_charset("utf8mb4");

$select = $conn->prepare("SELECT visual FROM monitoring WHERE id = ?");
if (!$select) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Data belum bisa dibaca."]);
    $conn->close();
    exit;
}

$rowId = (int)$id;
$select->bind_param("i", $rowId);
$select->execute();
$result = $select->get_result();
$row = $result ? $result->fetch_assoc() : null;
$select->close();

if (!$row) {
    http_response_code(404);
    echo json_encode(["ok" => false, "error" => "Data tidak ditemukan."]);
    $conn->close();
    exit;
}

$delete = $conn->prepare("DELETE FROM monitoring WHERE id = ?");
if (!$delete) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Data belum bisa dihapus."]);
    $conn->close();
    exit;
}

$delete->bind_param("i", $rowId);
$delete->execute();
$deletedRows = $delete->affected_rows;
$delete->close();
$conn->close();

if ($deletedRows < 1) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Data gagal dihapus."]);
    exit;
}

$fileDeleted = delete_photo_file($row["visual"] ?? "");
echo json_encode([
    "ok" => true,
    "id" => $rowId,
    "fileDeleted" => $fileDeleted,
    "message" => "Data capture berhasil dihapus.",
]);
