import argparse
import json
import sys
import time
from datetime import datetime
from pathlib import Path

import cv2
import mysql.connector


BASE_DIR = Path(__file__).resolve().parent
UPLOAD_DIR = BASE_DIR / "uploads"

DB_CONFIG = {
    "host": "localhost",
    "user": "root",
    "password": "",
    "database": "smart_waste",
    "use_pure": True,
}


def json_exit(payload, code=0):
    print(json.dumps(payload, ensure_ascii=False))
    raise SystemExit(code)


def parse_sensor(value):
    if value is None:
        return None

    value = str(value).strip()
    if value == "":
        return None

    try:
        return int(round(float(value)))
    except ValueError:
        raise ValueError("Nilai sensor harus berupa angka.")


def open_camera(index):
    backends = [cv2.CAP_DSHOW, cv2.CAP_ANY] if sys.platform.startswith("win") else [cv2.CAP_ANY]

    for backend in backends:
        cap = cv2.VideoCapture(index, backend)
        if cap.isOpened():
            return cap
        cap.release()

    raise RuntimeError(f"Kamera index {index} tidak bisa dibuka.")


def capture_frame(camera_index):
    cap = open_camera(camera_index)
    try:
        cap.set(cv2.CAP_PROP_FRAME_WIDTH, 1280)
        cap.set(cv2.CAP_PROP_FRAME_HEIGHT, 720)

        frame = None
        for _ in range(12):
            ok, candidate = cap.read()
            if ok and candidate is not None:
                frame = candidate
            time.sleep(0.04)

        if frame is None:
            raise RuntimeError("Kamera terbuka, tetapi frame tidak terbaca.")

        return frame
    finally:
        cap.release()


def save_frame(frame):
    UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
    filename = f"opencv_capture_{datetime.now().strftime('%Y%m%d_%H%M%S')}.jpg"
    path = UPLOAD_DIR / filename

    if not cv2.imwrite(str(path), frame):
        raise RuntimeError("Gagal menyimpan foto ke folder uploads.")

    return filename, path


def insert_monitoring(visual_path, sensor):
    conn = mysql.connector.connect(**DB_CONFIG)
    try:
        cursor = conn.cursor()
        cursor.execute(
            "INSERT INTO monitoring (visual, jarak, kapasitas, waktu) VALUES (%s, %s, %s, NOW())",
            (visual_path, sensor, sensor),
        )
        conn.commit()
        return cursor.lastrowid
    finally:
        try:
            cursor.close()
        except Exception:
            pass
        conn.close()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--camera", type=int, default=0)
    parser.add_argument("--sensor", default=None)
    args = parser.parse_args()

    try:
        sensor = parse_sensor(args.sensor)
        frame = capture_frame(args.camera)
        filename, path = save_frame(frame)
        visual_path = f"uploads/{filename}"
        row_id = insert_monitoring(visual_path, sensor)

        json_exit(
            {
                "ok": True,
                "id": row_id,
                "file": filename,
                "visual": visual_path,
                "url": visual_path,
                "sensor": sensor,
                "message": "Foto berhasil di-capture.",
            }
        )
    except Exception as exc:
        json_exit({"ok": False, "error": str(exc)}, 1)


if __name__ == "__main__":
    main()
