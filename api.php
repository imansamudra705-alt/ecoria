<?php
$conn = new mysqli("localhost", "root", "", "smart_waste");

if ($conn->connect_error) {
    die("Koneksi gagal");
}

$result = $conn->query("SELECT * FROM monitoring ORDER BY id DESC LIMIT 10");

$data = [];

while($row = $result->fetch_assoc()) {
    $data[] = $row;
}

header('Content-Type: application/json');
echo json_encode($data);
?>