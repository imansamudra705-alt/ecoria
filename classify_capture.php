<?php
header("Content-Type: application/json; charset=utf-8");
set_time_limit(180);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "error" => "Gunakan tombol capture dari halaman kamera."]);
    exit;
}

$id = trim((string)($_POST["id"] ?? ""));
if ($id !== "" && !ctype_digit($id)) {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "ID capture tidak valid."]);
    exit;
}

$sendTelegram = ($_POST["telegram"] ?? "") === "1";
$sensorStatus = trim((string)($_POST["sensor_status"] ?? ""));
$sensorDistance = trim((string)($_POST["sensor_distance"] ?? ""));
$sensorPort = trim((string)($_POST["sensor_port"] ?? ""));
$sensorThreshold = trim((string)($_POST["sensor_threshold"] ?? ""));

function python_command() {
    $candidates = [
        __DIR__ . DIRECTORY_SEPARATOR . ".venv" . DIRECTORY_SEPARATOR . "Scripts" . DIRECTORY_SEPARATOR . "python.exe",
        "C:\\Users\\ADC\\AppData\\Local\\Python\\pythoncore-3.14-64\\python.exe",
        "python",
    ];

    foreach ($candidates as $candidate) {
        if ($candidate === "python" || is_file($candidate)) {
            return escapeshellarg($candidate);
        }
    }

    return "python";
}

function decode_last_json($lines) {
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        $decoded = json_decode($lines[$i], true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return null;
}

$script = __DIR__ . DIRECTORY_SEPARATOR . "classify_capture.py";
$command = python_command() . " " . escapeshellarg($script);
if ($id !== "") {
    $command .= " --id " . escapeshellarg($id);
}
if ($sendTelegram) {
    $command .= " --telegram";
}
if ($sensorStatus !== "") {
    $command .= " --sensor-status " . escapeshellarg($sensorStatus);
}
if ($sensorDistance !== "") {
    $command .= " --sensor-distance " . escapeshellarg($sensorDistance);
}
if ($sensorPort !== "") {
    $command .= " --sensor-port " . escapeshellarg($sensorPort);
}
if ($sensorThreshold !== "") {
    $command .= " --sensor-threshold " . escapeshellarg($sensorThreshold);
}
$command .= " 2>&1";

$output = [];
$exitCode = 1;
exec($command, $output, $exitCode);

$payload = decode_last_json($output);
if (!$payload) {
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Deteksi jenis sampah gagal dijalankan.",
        "details" => implode("\n", $output),
    ]);
    exit;
}

if ($exitCode !== 0 || empty($payload["ok"])) {
    http_response_code(500);
    echo json_encode($payload);
    exit;
}

echo json_encode($payload);
