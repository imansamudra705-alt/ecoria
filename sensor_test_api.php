<?php
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "error" => "Gunakan tombol Test Sensor dari halaman web."]);
    exit;
}

$port = trim((string)($_POST["port"] ?? "COM3"));
$threshold = trim((string)($_POST["threshold"] ?? "10"));

if ($port === "" || !preg_match('/^COM[0-9]+$/i', $port)) {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "Port Arduino tidak valid."]);
    exit;
}

if ($threshold === "" || !is_numeric($threshold)) {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "Batas status harus berupa angka."]);
    exit;
}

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

$script = __DIR__ . DIRECTORY_SEPARATOR . "sensor_test.py";
$command = python_command()
    . " " . escapeshellarg($script)
    . " --port " . escapeshellarg(strtoupper($port))
    . " --threshold " . escapeshellarg($threshold)
    . " 2>&1";

$output = [];
$exitCode = 1;
$lockPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "smart_waste_sensor_" . strtoupper($port) . ".lock";
$lockHandle = fopen($lockPath, "c");
if (!$lockHandle) {
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Lock sensor tidak bisa dibuat."]);
    exit;
}

if (!flock($lockHandle, LOCK_EX)) {
    fclose($lockHandle);
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Sensor sedang dipakai proses lain."]);
    exit;
}

exec($command, $output, $exitCode);
flock($lockHandle, LOCK_UN);
fclose($lockHandle);

$payload = decode_last_json($output);
if (!$payload) {
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Test sensor gagal dijalankan.",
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
