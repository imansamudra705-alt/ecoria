<?php
header("Content-Type: application/json; charset=utf-8");
mysqli_report(MYSQLI_REPORT_OFF);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "error" => "Gunakan tombol Cek Sampah dari halaman kamera."]);
    exit;
}

function sensor_value($row) {
    foreach (["kapasitas", "jarak"] as $field) {
        if (isset($row[$field]) && $row[$field] !== "" && $row[$field] !== null) {
            return (float)$row[$field];
        }
    }

    return null;
}

function trash_status($value) {
    if ($value === null) {
        return ["Belum ada data sensor Arduino", "muted"];
    }

    if ($value < 10) {
        return ["Penuh", "danger"];
    }

    return ["Tidak Penuh", "ok"];
}

$conn = new mysqli("localhost", "root", "", "smart_waste");
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Koneksi database gagal."]);
    exit;
}

$conn->set_charset("utf8mb4");
$sql = "SELECT id, jarak, kapasitas, waktu FROM monitoring WHERE jarak IS NOT NULL OR kapasitas IS NOT NULL ORDER BY waktu DESC, id DESC LIMIT 1";
$result = $conn->query($sql);
$row = $result ? $result->fetch_assoc() : null;

if ($result) {
    $result->free();
}
$conn->close();

if (!$row) {
    echo json_encode([
        "ok" => true,
        "status" => "Belum ada data sensor Arduino",
        "className" => "muted",
        "sensor" => null,
        "waktu" => null,
    ]);
    exit;
}

$value = sensor_value($row);
[$statusText, $statusClass] = trash_status($value);

echo json_encode([
    "ok" => true,
    "id" => (int)$row["id"],
    "status" => $statusText,
    "className" => $statusClass,
    "sensor" => $value,
    "waktu" => $row["waktu"] ?? null,
]);
