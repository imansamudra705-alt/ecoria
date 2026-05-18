import argparse
import json

import mysql.connector

from bridge_final import (
    ANORGANIC_CLASSES,
    ORGANIC_CLASSES,
    classify_waste,
    detect_yolo,
    ensure_db_config,
    format_message,
    get_ai_analysis,
    read_frame_for_row,
    save_annotated_image,
    send_telegram,
    update_row_jenis,
)


def json_exit(payload, code=0):
    print(json.dumps(payload, ensure_ascii=False, default=str))
    raise SystemExit(code)


def get_row(row_id=None):
    conn = mysql.connector.connect(**ensure_db_config())
    try:
        cursor = conn.cursor(dictionary=True, buffered=True)
        if row_id:
            cursor.execute("SELECT * FROM monitoring WHERE id = %s LIMIT 1", (row_id,))
        else:
            cursor.execute("SELECT * FROM monitoring ORDER BY id DESC LIMIT 1")
        return cursor.fetchone()
    finally:
        try:
            cursor.close()
        except Exception:
            pass
        conn.close()


def ensure_detection_column():
    conn = mysql.connector.connect(**ensure_db_config())
    try:
        cursor = conn.cursor()
        cursor.execute("SHOW COLUMNS FROM monitoring LIKE 'deteksi_sampah'")
        if not cursor.fetchone():
            cursor.execute("ALTER TABLE monitoring ADD COLUMN deteksi_sampah VARCHAR(20) NULL")
        cursor.execute("SHOW COLUMNS FROM monitoring LIKE 'analisis_ai'")
        if not cursor.fetchone():
            cursor.execute("ALTER TABLE monitoring ADD COLUMN analisis_ai TEXT NULL")
        conn.commit()
    finally:
        try:
            cursor.close()
        except Exception:
            pass
        conn.close()


def ensure_analysis_column():
    conn = mysql.connector.connect(**ensure_db_config())
    try:
        cursor = conn.cursor()
        cursor.execute("SHOW COLUMNS FROM monitoring LIKE 'analisis_ai'")
        if not cursor.fetchone():
            cursor.execute("ALTER TABLE monitoring ADD COLUMN analisis_ai TEXT NULL")
            conn.commit()
    finally:
        try:
            cursor.close()
        except Exception:
            pass
        conn.close()


def waste_presence(detections, classification):
    waste_labels = ORGANIC_CLASSES | ANORGANIC_CLASSES
    hits = [
        detection
        for detection in detections
        if detection["label"].lower() in waste_labels and float(detection["confidence"]) >= 0.35
    ]

    if hits:
        return "Ada Sampah", hits

    if classification.get("category") == "Tidak Ada Sampah":
        return "Tidak Ada Sampah", []

    if classification.get("category") in {"Organik", "Anorganik"}:
        return "Ada Sampah", []

    return "Tidak Ada Sampah", []


def update_row_detection(row_id, status):
    if not row_id or status not in {"Ada Sampah", "Tidak Ada Sampah"}:
        return

    ensure_detection_column()
    conn = mysql.connector.connect(**ensure_db_config())
    try:
        cursor = conn.cursor()
        cursor.execute("UPDATE monitoring SET deteksi_sampah = %s WHERE id = %s", (status, row_id))
        conn.commit()
    finally:
        try:
            cursor.close()
        except Exception:
            pass
        conn.close()


def update_row_analysis(row_id, analysis):
    if not row_id or analysis is None:
        return

    ensure_analysis_column()
    conn = mysql.connector.connect(**ensure_db_config())
    try:
        cursor = conn.cursor()
        cursor.execute("UPDATE monitoring SET analisis_ai = %s WHERE id = %s", (analysis, row_id))
        conn.commit()
    finally:
        try:
            cursor.close()
        except Exception:
            pass
        conn.close()


def build_sensor_report(args):
    if not args.sensor_status:
        return None

    return {
        "status": args.sensor_status,
        "distance": args.sensor_distance,
        "port": args.sensor_port,
        "threshold": args.sensor_threshold,
    }


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--id", type=int, default=None)
    parser.add_argument("--telegram", action="store_true", help="Kirim laporan hasil deteksi ke Telegram.")
    parser.add_argument("--sensor-status", default=None)
    parser.add_argument("--sensor-distance", default=None)
    parser.add_argument("--sensor-port", default=None)
    parser.add_argument("--sensor-threshold", default=None)
    args = parser.parse_args()

    try:
        row = get_row(args.id)
        if not row:
            json_exit({"ok": False, "error": "Data capture tidak ditemukan."}, 1)

        frame, image_path, visual_path = read_frame_for_row(row)
        detections = detect_yolo(frame)
        classification = classify_waste(detections, frame)
        presence, waste_hits = waste_presence(detections, classification)
        update_row_jenis(row.get("id"), classification["category"])
        update_row_detection(row.get("id"), presence)
        annotated_path = save_annotated_image(frame, detections)
        analysis = None

        if args.telegram:
            analysis = get_ai_analysis(row.get("kapasitas") or row.get("jarak"), classification, detections)
            update_row_analysis(row.get("id"), analysis)
            row["deteksi_sampah"] = presence
            message = format_message(row, classification, detections, analysis, visual_path, build_sensor_report(args))
            send_telegram(message, annotated_path or image_path)

        json_exit(
            {
                "ok": True,
                "id": row.get("id"),
                "visual": visual_path,
                "jenis": "Kosong" if classification["category"] == "Tidak Ada Sampah" else classification["category"],
                "deteksi_sampah": presence,
                "waste_detections": waste_hits,
                "classification": classification,
                "detections": detections,
                "annotated": str(annotated_path) if annotated_path else None,
                "telegram_sent": bool(args.telegram),
                "sensor_report": build_sensor_report(args),
                "analysis": analysis,
            }
        )
    except Exception as exc:
        json_exit({"ok": False, "error": str(exc)}, 1)


if __name__ == "__main__":
    main()
