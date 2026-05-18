<?php
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "error" => "Gunakan tombol capture dari halaman kamera."]);
    exit;
}

$sensor = trim((string)($_POST["sensor"] ?? ""));
if ($sensor !== "" && !is_numeric($sensor)) {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "Nilai sensor harus berupa angka."]);
    exit;
}

$camera = trim((string)($_POST["camera"] ?? "0"));
if ($camera === "" || !ctype_digit($camera)) {
    http_response_code(422);
    echo json_encode(["ok" => false, "error" => "Index kamera tidak valid."]);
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

$script = __DIR__ . DIRECTORY_SEPARATOR . "capture_opencv.py";
$command = python_command()
    . " " . escapeshellarg($script)
    . " --camera " . escapeshellarg($camera)
    . " --sensor " . escapeshellarg($sensor)
    . " 2>&1";

$output = [];
$exitCode = 1;
exec($command, $output, $exitCode);

$payload = decode_last_json($output);
if (!$payload) {
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Capture gagal dijalankan.",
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
