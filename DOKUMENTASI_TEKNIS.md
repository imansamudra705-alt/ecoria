# Dokumentasi Teknis Proyek Smart Waste Ecoria

## 1. Ringkasan

Smart Waste Ecoria adalah aplikasi monitoring tempat sampah berbasis web yang berjalan di XAMPP. Sistem menggabungkan:

- Web dashboard PHP untuk melihat data monitoring.
- Kamera OpenCV untuk mengambil foto dari kamera utama atau webcam external.
- Deteksi sampah memakai YOLO dan logika klasifikasi Organik, Anorganik, atau Kosong.
- Sensor ultrasonic Arduino HC-SR04 untuk membaca jarak isi tempat sampah.
- Laporan Telegram berisi status sensor, hasil deteksi kamera, dan analisis AI.
- Mode otomatis pada `kamera6.php` yang menjalankan Capture Foto 2, Cek Sampah, Telegram, dan refresh halaman setiap 5 detik.

URL utama yang dipakai:

```text
http://localhost/smart_waste/kamera6.php#camera
```

## 2. Teknologi

| Komponen | Teknologi |
| --- | --- |
| Web server | XAMPP Apache |
| Backend web | PHP |
| Database | MySQL/MariaDB |
| Computer vision | Python, OpenCV |
| Deteksi objek | YOLOv3-tiny |
| Sensor | Arduino HC-SR04 via serial COM |
| Notifikasi | Telegram Bot API |
| Analisis AI | OpenRouter API |

## 3. Struktur Folder

```text
smart_waste/
  api.php
  index.php
  kamera.php sampai kamera6.php
  capture_opencv.php
  capture_opencv.py
  classify_capture.php
  classify_capture.py
  sensor_test.php
  sensor_test_api.php
  sensor_test.py
  check_sampah.php
  delete_capture.php
  bridge_final.py
  bridge_ai_waste.py
  web01_capture.php
  arduino/
    smartwaste/
      smartwaste.ino
  models/
    yolo/
      yolov3-tiny.cfg
      yolov3-tiny.weights
      coco.names
      *.jpg dan *.json referensi scene
  uploads/
    hasil capture kamera dan gambar anotasi
  .env.example
  .gitignore
```

Catatan:

- `uploads/` adalah folder runtime untuk hasil capture dan tidak perlu masuk Git.
- `backup/`, `__pycache__/`, file `.log`, dan arsip `.rar` diabaikan oleh Git.
- Token Telegram dan API key OpenRouter tidak boleh ditulis langsung ke source code. Gunakan environment variable.

## 4. Database

Nama database:

```sql
smart_waste
```

Tabel utama:

```sql
CREATE TABLE IF NOT EXISTS monitoring (
  id INT AUTO_INCREMENT PRIMARY KEY,
  visual VARCHAR(255) NULL,
  jarak FLOAT NULL,
  kapasitas FLOAT NULL,
  jenis VARCHAR(30) NULL,
  deteksi_sampah VARCHAR(20) NULL,
  analisis_ai TEXT NULL,
  waktu DATETIME NULL DEFAULT CURRENT_TIMESTAMP
);
```

Kolom penting:

| Kolom | Fungsi |
| --- | --- |
| `id` | ID data monitoring |
| `visual` | Path gambar, contoh `uploads/opencv_capture_YYYYMMDD_HHMMSS.jpg` |
| `jarak` | Nilai jarak sensor ultrasonic dalam cm |
| `kapasitas` | Nilai jarak/kapasitas yang juga dipakai UI |
| `jenis` | Hasil klasifikasi: `Organik`, `Anorganik`, atau `Kosong` |
| `deteksi_sampah` | Status keberadaan sampah: `Ada Sampah` atau `Tidak Ada Sampah` |
| `analisis_ai` | Ringkasan analisis dari AI |
| `waktu` | Waktu data dibuat |

Beberapa halaman seperti `kamera5.php`, `kamera6.php`, dan `classify_capture.py` otomatis menambah kolom `deteksi_sampah` dan `analisis_ai` jika belum ada.

## 5. Konfigurasi Environment

Buat environment variable berikut di Windows sebelum menjalankan fitur Telegram dan AI:

```text
TELEGRAM_TOKEN=isi_token_bot_telegram
TELEGRAM_CHAT_ID=isi_chat_id
OPENROUTER_KEY=isi_api_key_openrouter
```

Contoh file tersedia di:

```text
.env.example
```

Jika environment variable belum diisi:

- Capture kamera tetap bisa berjalan.
- Klasifikasi lokal tetap bisa berjalan.
- Pengiriman Telegram dan analisis AI dapat gagal atau dilewati, tergantung script yang dipanggil.

## 6. Dependensi Python

Install Python package yang dibutuhkan:

```powershell
pip install opencv-python mysql-connector-python numpy requests pyTelegramBotAPI pyserial
```

Jika memakai virtual environment:

```powershell
cd C:\xampp\htdocs\smart_waste
python -m venv .venv
.\.venv\Scripts\activate
pip install opencv-python mysql-connector-python numpy requests pyTelegramBotAPI pyserial
```

Wrapper PHP akan mencari Python dalam urutan:

1. `C:\xampp\htdocs\smart_waste\.venv\Scripts\python.exe`
2. `C:\Users\ADC\AppData\Local\Python\pythoncore-3.14-64\python.exe`
3. `python` dari PATH

## 7. Alur Sistem

### 7.1 Alur Capture Kamera

1. User menekan tombol Capture atau mode otomatis berjalan.
2. JavaScript memanggil `capture_opencv.php` via `fetch`.
3. `capture_opencv.php` menjalankan `capture_opencv.py`.
4. `capture_opencv.py` membuka kamera OpenCV berdasarkan index kamera.
5. Foto disimpan ke folder `uploads/`.
6. Data baru dimasukkan ke tabel `monitoring`.
7. Response JSON dikirim kembali ke halaman web.

Kamera external pada halaman `kamera6.php` memakai index:

```text
camera = 1
```

### 7.2 Alur Klasifikasi Sampah

1. Setelah capture berhasil, JavaScript memanggil `classify_capture.php`.
2. `classify_capture.php` menjalankan `classify_capture.py`.
3. `classify_capture.py` mengambil row monitoring berdasarkan `id`.
4. Gambar dibaca dari kolom `visual`.
5. `bridge_final.py` menjalankan deteksi YOLO dan klasifikasi visual.
6. Kolom `jenis`, `deteksi_sampah`, dan `analisis_ai` diperbarui.
7. Jika parameter `telegram=1`, sistem mengirim laporan Telegram.

### 7.3 Alur Sensor Arduino

1. Tombol Cek Sampah atau mode otomatis memanggil `sensor_test_api.php`.
2. `sensor_test_api.php` menjalankan `sensor_test.py`.
3. `sensor_test.py` membaca data serial Arduino.
4. Nilai jarak dibandingkan dengan threshold.
5. Jika jarak kurang dari threshold, status adalah `Penuh`.
6. Jika jarak sama dengan atau lebih dari threshold, status adalah `Kosong`.

Default:

```text
Port: COM3
Baud rate: 9600
Threshold: 10 cm
```

### 7.4 Alur Mode Otomatis Kamera 6

Halaman:

```text
http://localhost/smart_waste/kamera6.php#camera
```

Tombol:

```text
Aktifkan Capture Foto 2
```

Saat aktif, sistem menjalankan siklus berikut setiap 5 detik:

1. Cek sensor Arduino.
2. Capture Foto 2 dari webcam external.
3. Klasifikasi sampah.
4. Kirim laporan Telegram.
5. Simpan waktu siklus berikutnya ke `localStorage`.
6. Refresh halaman dan kembali ke section `#camera`.

Konstanta interval berada di `kamera6.php`:

```javascript
const autoCycleIntervalMs = 5000;
```

Status aktif monitor disimpan di browser dengan key:

```text
smartWasteKamera6AutoCamera
smartWasteKamera6AutoCameraNextRun
```

## 8. Endpoint Lokal

| File | Method | Fungsi |
| --- | --- | --- |
| `capture_opencv.php` | POST | Capture kamera dan insert row monitoring |
| `classify_capture.php` | POST | Klasifikasi row capture dan opsional kirim Telegram |
| `sensor_test_api.php` | POST | Baca sensor Arduino via serial |
| `check_sampah.php` | GET/POST | Ambil status sampah terbaru dari database |
| `delete_capture.php` | POST | Hapus data capture dan file gambar |
| `api.php` | GET | Ambil 10 data monitoring terbaru |

## 9. File Utama

### `kamera6.php`

Halaman dashboard terbaru. Fitur utama:

- Dashboard status terbaru.
- Control otomatis.
- Camera monitor.
- Capture Foto 2 dari webcam external.
- Cek sensor Arduino.
- Deteksi sampah dan jenis sampah.
- Laporan Telegram.
- Auto refresh setiap 5 detik pada mode monitor camera.

### `capture_opencv.py`

Tanggung jawab:

- Membuka kamera dengan OpenCV.
- Mengambil frame.
- Menyimpan foto ke `uploads/`.
- Insert row baru ke database.
- Mengembalikan JSON ke PHP.

### `classify_capture.py`

Tanggung jawab:

- Membaca row monitoring.
- Menjalankan deteksi YOLO melalui `bridge_final.py`.
- Menentukan status `Ada Sampah` atau `Tidak Ada Sampah`.
- Menentukan jenis `Organik`, `Anorganik`, atau `Kosong`.
- Mengupdate database.
- Mengirim Telegram jika diminta.

### `bridge_final.py`

Tanggung jawab:

- Konfigurasi database, Telegram, dan OpenRouter.
- Load asset YOLO.
- Deteksi objek dengan OpenCV DNN.
- Logika klasifikasi sampah.
- Analisis AI.
- Format pesan Telegram.
- Kirim pesan atau foto ke Telegram.

### `sensor_test.py`

Tanggung jawab:

- Membuka serial port Arduino.
- Membaca beberapa sample jarak.
- Menghasilkan status `Penuh` atau `Kosong`.
- Mengembalikan JSON.

### `arduino/smartwaste/smartwaste.ino`

Sketch Arduino untuk membaca sensor ultrasonic HC-SR04 dan mengirim jarak via serial.

## 10. Setup dari Awal

1. Copy project ke:

```text
C:\xampp\htdocs\smart_waste
```

2. Jalankan Apache dan MySQL dari XAMPP Control Panel.

3. Buat database:

```sql
CREATE DATABASE IF NOT EXISTS smart_waste;
USE smart_waste;
CREATE TABLE IF NOT EXISTS monitoring (
  id INT AUTO_INCREMENT PRIMARY KEY,
  visual VARCHAR(255) NULL,
  jarak FLOAT NULL,
  kapasitas FLOAT NULL,
  jenis VARCHAR(30) NULL,
  deteksi_sampah VARCHAR(20) NULL,
  analisis_ai TEXT NULL,
  waktu DATETIME NULL DEFAULT CURRENT_TIMESTAMP
);
```

4. Install dependensi Python:

```powershell
pip install opencv-python mysql-connector-python numpy requests pyTelegramBotAPI pyserial
```

5. Upload sketch Arduino dari:

```text
arduino/smartwaste/smartwaste.ino
```

6. Pastikan port Arduino sesuai, default:

```text
COM3
```

7. Buka halaman:

```text
http://localhost/smart_waste/kamera6.php#camera
```

8. Klik:

```text
Aktifkan Capture Foto 2
```

## 11. Cara Uji Manual

### Uji PHP syntax

```powershell
C:\xampp\php\php.exe -l kamera6.php
```

### Uji kamera external

```powershell
python capture_opencv.py --camera 1
```

### Uji sensor Arduino

```powershell
python sensor_test.py --port COM3 --threshold 10
```

### Uji klasifikasi capture terbaru

```powershell
python classify_capture.py
```

### Uji klasifikasi capture tertentu

```powershell
python classify_capture.py --id 1
```

### Uji klasifikasi dan Telegram

```powershell
python classify_capture.py --id 1 --telegram
```

## 12. Troubleshooting

### Kamera tidak terbuka

Kemungkinan penyebab:

- Index kamera salah.
- Webcam sedang dipakai aplikasi lain.
- Driver kamera belum aktif.

Solusi:

- Coba `--camera 0`, lalu `--camera 1`.
- Tutup aplikasi kamera lain.
- Cabut dan pasang ulang webcam external.

### Port Arduino access denied

Kemungkinan penyebab:

- Arduino Serial Monitor masih terbuka.
- Proses sensor sebelumnya belum selesai.

Solusi:

- Tutup Arduino IDE Serial Monitor atau Serial Plotter.
- Tunggu beberapa detik lalu ulangi.
- Pastikan port sesuai, misalnya `COM3`.

### Telegram tidak terkirim

Kemungkinan penyebab:

- `TELEGRAM_TOKEN` kosong.
- `TELEGRAM_CHAT_ID` kosong.
- Bot belum pernah di-start oleh user.
- Koneksi internet bermasalah.

Solusi:

- Isi environment variable.
- Buka Telegram dan tekan Start pada bot.
- Cek koneksi internet.

### OpenRouter gagal

Kemungkinan penyebab:

- `OPENROUTER_KEY` kosong atau salah.
- Kuota API habis.
- Endpoint API tidak bisa diakses.

Solusi:

- Set environment variable `OPENROUTER_KEY`.
- Cek dashboard OpenRouter.
- Uji koneksi internet.

### Database gagal

Kemungkinan penyebab:

- MySQL XAMPP belum berjalan.
- Database `smart_waste` belum dibuat.
- Tabel `monitoring` belum tersedia.

Solusi:

- Start MySQL dari XAMPP.
- Buat database dan tabel sesuai SQL di dokumentasi ini.

## 13. Keamanan

Jangan commit file berikut ke GitHub:

- `.env`
- backup lama yang berisi token.
- hasil capture pribadi di `uploads/`.
- file log yang mungkin berisi error sensitif.

Jika token atau API key pernah masuk commit atau pernah terlihat di GitHub:

1. Rotate token/API key dari dashboard provider.
2. Hapus secret dari source code.
3. Bersihkan history Git sebelum push ulang.

## 14. Catatan GitHub

Repo GitHub:

```text
https://github.com/imansamudra705-alt/ecoria
```

Branch utama:

```text
main
```

File yang diabaikan oleh Git diatur di:

```text
.gitignore
```

