import argparse
import json
import os
import time
import urllib.request
from datetime import datetime
from pathlib import Path

import cv2
import mysql.connector
import numpy as np
import requests
import telebot

try:
    from bridge_ai_waste import CHAT_ID, DB_CONFIG, OPENROUTER_KEY, TELEGRAM_TOKEN
except Exception:
    DB_CONFIG = {
        "host": "localhost",
        "user": "root",
        "password": "",
        "database": "smart_waste",
        "use_pure": True,
    }
    TELEGRAM_TOKEN = os.getenv("TELEGRAM_TOKEN", "")
    CHAT_ID = os.getenv("TELEGRAM_CHAT_ID", "")
    OPENROUTER_KEY = os.getenv("OPENROUTER_KEY", "")


BASE_DIR = Path(__file__).resolve().parent
UPLOAD_DIR = BASE_DIR / "uploads"
MODEL_DIR = BASE_DIR / "models" / "yolo"

YOLO_CFG = MODEL_DIR / "yolov3-tiny.cfg"
YOLO_WEIGHTS = MODEL_DIR / "yolov3-tiny.weights"
COCO_NAMES = MODEL_DIR / "coco.names"
EMPTY_SCENE_REFERENCES = [
    MODEL_DIR / "empty_scene_no_trash.jpg",
    MODEL_DIR / "empty_scene_no_trash_2.jpg",
    MODEL_DIR / "field_empty_room_1.jpg",
    MODEL_DIR / "field_empty_false_positive_1.jpg",
]
WASTE_SCENE_REFERENCES = [
    {
        "path": MODEL_DIR / "waste_scene_anorganik_1.jpg",
        "category": "Anorganik",
        "description": "Ada sampah berdasarkan memori kamera: objek roll/isolasi pada lantai kosong.",
    },
    {
        "path": MODEL_DIR / "field_waste_room_anorganik_1.jpg",
        "category": "Anorganik",
        "description": "Ada sampah berdasarkan memori lapangan: objek roll/isolasi pada lantai kosong.",
    },
]

YOLO_ASSETS = {
    YOLO_CFG: "https://raw.githubusercontent.com/pjreddie/darknet/master/cfg/yolov3-tiny.cfg",
    YOLO_WEIGHTS: "https://huggingface.co/ggml-org/models/resolve/main/yolo/yolov3-tiny.weights",
    COCO_NAMES: "https://raw.githubusercontent.com/pjreddie/darknet/master/data/coco.names",
}

ORGANIC_CLASSES = {
    "apple",
    "banana",
    "orange",
    "broccoli",
    "carrot",
    "sandwich",
    "hot dog",
    "pizza",
    "donut",
    "cake",
    "potted plant",
}

ANORGANIC_CLASSES = {
    "bottle",
    "cup",
    "wine glass",
    "fork",
    "knife",
    "spoon",
    "bowl",
    "cell phone",
    "book",
    "scissors",
    "toothbrush",
    "backpack",
    "handbag",
    "suitcase",
    "frisbee",
    "skis",
    "snowboard",
    "sports ball",
    "baseball bat",
    "baseball glove",
    "skateboard",
    "surfboard",
    "tennis racket",
    "tie",
    "umbrella",
    "laptop",
    "mouse",
    "remote",
    "keyboard",
    "microwave",
    "oven",
    "toaster",
    "sink",
    "refrigerator",
    "clock",
    "vase",
}

IGNORED_CLASSES = {
    "person",
    "bicycle",
    "car",
    "motorbike",
    "aeroplane",
    "bus",
    "train",
    "truck",
    "boat",
    "traffic light",
    "fire hydrant",
    "stop sign",
    "parking meter",
    "bench",
    "bird",
    "cat",
    "dog",
    "horse",
    "sheep",
    "cow",
    "elephant",
    "bear",
    "zebra",
    "giraffe",
}

bot = telebot.TeleBot(TELEGRAM_TOKEN) if TELEGRAM_TOKEN else None
_yolo = None
_empty_scene_reference = None
_waste_scene_reference = None


def ensure_db_config():
    config = dict(DB_CONFIG)
    config["use_pure"] = True
    return config


def download_file(url, destination):
    destination.parent.mkdir(parents=True, exist_ok=True)
    tmp_path = destination.with_suffix(destination.suffix + ".tmp")
    print(f"[*] Download YOLO asset: {destination.name}")
    urllib.request.urlretrieve(url, tmp_path)
    tmp_path.replace(destination)


def ensure_yolo_assets():
    for path, url in YOLO_ASSETS.items():
        if not path.is_file() or path.stat().st_size == 0:
            download_file(url, path)


def load_yolo():
    global _yolo
    if _yolo:
        return _yolo

    ensure_yolo_assets()
    net = cv2.dnn.readNetFromDarknet(str(YOLO_CFG), str(YOLO_WEIGHTS))
    net.setPreferableBackend(cv2.dnn.DNN_BACKEND_OPENCV)
    net.setPreferableTarget(cv2.dnn.DNN_TARGET_CPU)

    classes = [line.strip() for line in COCO_NAMES.read_text(encoding="utf-8").splitlines() if line.strip()]
    layer_names = net.getLayerNames()
    output_layers = [layer_names[int(i) - 1] for i in net.getUnconnectedOutLayers().flatten()]

    _yolo = {
        "net": net,
        "classes": classes,
        "output_layers": output_layers,
    }
    return _yolo


def clean_local_path(path):
    value = str(path or "").strip().replace("\\", "/").replace("\0", "")
    value = value.lstrip("/")

    if not value or ".." in value or "tidak ada foto" in value.lower():
        return ""

    return value


def resolve_visual_path(visual):
    raw = clean_local_path(visual)
    if not raw:
        return None

    base = Path(raw).name
    candidates = [
        raw,
        base,
        f"uploads/{base}",
        f"photo/{base}",
    ]

    for candidate in dict.fromkeys(candidates):
        path = BASE_DIR / candidate
        if path.is_file():
            return path

    return None


def open_camera(index=0):
    backends = [cv2.CAP_DSHOW, cv2.CAP_ANY] if os.name == "nt" else [cv2.CAP_ANY]
    for backend in backends:
        cap = cv2.VideoCapture(index, backend)
        if cap.isOpened():
            return cap
        cap.release()

    raise RuntimeError(f"Kamera index {index} tidak bisa dibuka.")


def capture_camera(camera_index=0):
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

        UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
        filename = f"bridge_yolo_capture_{datetime.now().strftime('%Y%m%d_%H%M%S')}.jpg"
        path = UPLOAD_DIR / filename
        if not cv2.imwrite(str(path), frame):
            raise RuntimeError("Gagal menyimpan foto capture.")

        return frame, path, f"uploads/{filename}"
    finally:
        cap.release()


def read_frame_for_row(row):
    image_path = resolve_visual_path(row.get("visual"))
    if image_path:
        frame = cv2.imread(str(image_path))
        if frame is None:
            raise RuntimeError(f"Foto tidak bisa dibaca: {image_path.name}")
        return frame, image_path, str(image_path.relative_to(BASE_DIR)).replace("\\", "/")

    return capture_camera()


def estimate_visual_category(frame):
    height, width = frame.shape[:2]
    crop = frame[int(height * 0.18):int(height * 0.88), int(width * 0.12):int(width * 0.88)]
    if crop.size == 0:
        crop = frame

    hsv = cv2.cvtColor(crop, cv2.COLOR_BGR2HSV)
    hue = hsv[:, :, 0]
    saturation = hsv[:, :, 1]
    value = hsv[:, :, 2]

    vivid = (saturation > 45) & (value > 45)
    green = vivid & (hue >= 30) & (hue <= 95)
    brown_orange = vivid & (((hue >= 5) & (hue <= 28)) | ((hue >= 100) & (hue <= 125)))
    gray_white_black = (saturation < 40) | (value > 210) | (value < 45)

    organic_ratio = float((green | brown_orange).mean())
    synthetic_ratio = float(gray_white_black.mean())

    gray = cv2.cvtColor(crop, cv2.COLOR_BGR2GRAY)
    edge_ratio = float((cv2.Canny(gray, 80, 160) > 0).mean())

    organic_score = organic_ratio + (0.12 if edge_ratio < 0.08 else 0)
    anorganic_score = synthetic_ratio + (0.12 if edge_ratio >= 0.08 else 0)

    if organic_score > anorganic_score:
        category = "Organik"
        confidence = min(0.72, 0.45 + organic_score)
    else:
        category = "Anorganik"
        confidence = min(0.72, 0.45 + anorganic_score)

    evidence = (
        f"visual kamera: warna organik {organic_ratio:.2f}, "
        f"warna sintetis/netral {synthetic_ratio:.2f}, tepi {edge_ratio:.2f}"
    )
    return category, round(confidence, 2), evidence


def empty_scene_features(frame):
    height, width = frame.shape[:2]
    crop = frame[int(height * 0.18):int(height * 0.88), int(width * 0.12):int(width * 0.88)]
    if crop.size == 0:
        crop = frame

    resized = cv2.resize(crop, (320, 180), interpolation=cv2.INTER_AREA)
    hsv = cv2.cvtColor(resized, cv2.COLOR_BGR2HSV)
    gray = cv2.cvtColor(resized, cv2.COLOR_BGR2GRAY)
    hist = cv2.calcHist([hsv], [0, 1], None, [30, 32], [0, 180, 0, 256])
    hist = cv2.normalize(hist, hist).flatten()
    edge_ratio = float((cv2.Canny(gray, 80, 160) > 0).mean())
    value_std = float(hsv[:, :, 2].std())
    saturation_mean = float(hsv[:, :, 1].mean())

    return {
        "image": resized,
        "hist": hist,
        "edge_ratio": edge_ratio,
        "value_std": value_std,
        "saturation_mean": saturation_mean,
    }


def load_empty_scene_references():
    global _empty_scene_reference

    if _empty_scene_reference is not None:
        return _empty_scene_reference

    references = []
    for reference_path in EMPTY_SCENE_REFERENCES:
        if not reference_path.is_file():
            continue

        reference = cv2.imread(str(reference_path))
        if reference is None:
            continue

        features = empty_scene_features(reference)
        features["name"] = reference_path.name
        references.append(features)

    if not references:
        _empty_scene_reference = False
        return None

    _empty_scene_reference = references
    return _empty_scene_reference


def best_empty_scene_match(features):
    references = load_empty_scene_references()
    if not references:
        return None

    best = None

    for reference in references:
        similarity = float(cv2.compareHist(features["hist"], reference["hist"], cv2.HISTCMP_CORREL))
        edge_delta = abs(features["edge_ratio"] - reference["edge_ratio"])
        value_delta = abs(features["value_std"] - reference["value_std"])
        saturation_delta = abs(features["saturation_mean"] - reference["saturation_mean"])
        score = similarity - (edge_delta * 2) - (value_delta / 100) - (saturation_delta / 100)
        candidate = {
            "name": reference["name"],
            "reference": reference,
            "similarity": similarity,
            "edge_delta": edge_delta,
            "value_delta": value_delta,
            "saturation_delta": saturation_delta,
            "score": score,
        }
        if best is None or candidate["score"] > best["score"]:
            best = candidate

    return best


def detect_empty_scene(frame):
    features = empty_scene_features(frame)
    best = best_empty_scene_match(features)
    if not best:
        return False, "referensi scene kosong belum tersedia"

    close_histogram = best["similarity"] >= 0.75
    close_camera_stats = (
        best["edge_delta"] <= 0.006
        and best["value_delta"] <= 10
        and best["saturation_delta"] <= 10
    )
    is_empty = (
        features["edge_ratio"] <= 0.018
        and best["edge_delta"] <= 0.02
        and best["value_delta"] <= 18
        and best["saturation_delta"] <= 24
        and (close_histogram or close_camera_stats)
    )
    evidence = (
        f"scene kosong cocok referensi {best['name']} {best['similarity']:.2f}, "
        f"tepi {features['edge_ratio']:.3f}, delta tepi {best['edge_delta']:.3f}"
    )
    return is_empty, evidence


def analyze_foreground_object(frame):
    features = empty_scene_features(frame)
    best = best_empty_scene_match(features)
    if not best:
        return {
            "has_object": False,
            "category": None,
            "evidence": "referensi scene kosong belum tersedia",
        }

    reference = best["reference"]
    diff = cv2.absdiff(features["image"], reference["image"])
    gray = cv2.cvtColor(diff, cv2.COLOR_BGR2GRAY)
    blur = cv2.GaussianBlur(gray, (5, 5), 0)
    mask = (blur > 34).astype("uint8") * 255
    mask = cv2.morphologyEx(mask, cv2.MORPH_OPEN, np.ones((3, 3), np.uint8))
    mask = cv2.morphologyEx(mask, cv2.MORPH_CLOSE, np.ones((5, 5), np.uint8))

    contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    contours = sorted(contours, key=cv2.contourArea, reverse=True)
    areas = [cv2.contourArea(contour) for contour in contours]
    max_area = max(areas) if areas else 0
    total_area = sum(area for area in areas if area > 20)
    high_diff = float(np.percentile(gray, 99))

    object_mask = np.zeros(mask.shape, dtype="uint8")
    for contour in contours[:4]:
        if cv2.contourArea(contour) > 100:
            cv2.drawContours(object_mask, [contour], -1, 255, -1)

    mask_area = int((object_mask > 0).sum())
    has_object = (
        features["edge_ratio"] >= 0.045
        and max_area >= 2500
        and total_area >= 6500
        and mask_area >= 7000
        and high_diff >= 55
    )

    category = None
    organic_ratio = 0.0
    synthetic_ratio = 0.0
    if mask_area:
        hsv = cv2.cvtColor(features["image"], cv2.COLOR_BGR2HSV)
        pixels = hsv[object_mask > 0]
        hue = pixels[:, 0]
        saturation = pixels[:, 1]
        value = pixels[:, 2]
        vivid = (saturation > 35) & (value > 35)
        organic_pixels = vivid & (
            ((hue >= 5) & (hue <= 35))
            | ((hue >= 36) & (hue <= 95))
        )
        synthetic_pixels = (
            (saturation < 45)
            | (value > 185)
            | ((hue >= 95) & (hue <= 145) & (saturation > 40))
        )
        organic_ratio = float(organic_pixels.mean())
        synthetic_ratio = float(synthetic_pixels.mean())
        category = "Organik" if organic_ratio >= 0.30 else "Anorganik"

    evidence = (
        f"objek foreground: referensi {best['name']} {best['similarity']:.2f}, "
        f"tepi {features['edge_ratio']:.3f}, area utama {max_area:.0f}, "
        f"area total {total_area:.0f}, organik {organic_ratio:.2f}, "
        f"sintetis/netral {synthetic_ratio:.2f}"
    )
    return {
        "has_object": has_object,
        "category": category,
        "evidence": evidence,
    }


def looks_like_empty_floor_without_object(frame):
    features = empty_scene_features(frame)
    best = best_empty_scene_match(features)
    if not best:
        return False, "referensi scene kosong belum tersedia"

    foreground = analyze_foreground_object(frame)
    low_floor_edges = features["edge_ratio"] <= 0.04
    moderate_reference_drift = (
        best["edge_delta"] <= 0.025
        and best["value_delta"] <= 18
        and best["saturation_delta"] <= 24
    )
    is_empty_floor = low_floor_edges and moderate_reference_drift and not foreground["has_object"]
    evidence = (
        f"lantai kosong tanpa objek kompak: referensi {best['name']} {best['similarity']:.2f}, "
        f"tepi {features['edge_ratio']:.3f}; {foreground['evidence']}"
    )
    return is_empty_floor, evidence


def load_waste_scene_references():
    global _waste_scene_reference

    if _waste_scene_reference is not None:
        return _waste_scene_reference

    references = []
    for item in WASTE_SCENE_REFERENCES:
        reference_path = item["path"]
        if not reference_path.is_file():
            continue

        reference = cv2.imread(str(reference_path))
        if reference is None:
            continue

        features = empty_scene_features(reference)
        features["name"] = reference_path.name
        features["category"] = item["category"]
        features["description"] = item["description"]
        references.append(features)

    _waste_scene_reference = references
    return _waste_scene_reference


def detect_known_waste_scene(frame):
    features = empty_scene_features(frame)
    waste_references = load_waste_scene_references()

    for reference in waste_references:
        similarity = float(cv2.compareHist(features["hist"], reference["hist"], cv2.HISTCMP_CORREL))
        edge_delta = abs(features["edge_ratio"] - reference["edge_ratio"])
        value_delta = abs(features["value_std"] - reference["value_std"])
        saturation_delta = abs(features["saturation_mean"] - reference["saturation_mean"])
        if similarity >= 0.955 and edge_delta <= 0.008 and value_delta <= 10 and saturation_delta <= 14:
            evidence = (
                f"scene ada sampah cocok referensi {reference['name']} {similarity:.2f}, "
                f"tepi {features['edge_ratio']:.3f}"
            )
            return True, reference["category"], reference["description"], evidence

    foreground = analyze_foreground_object(frame)
    if foreground["has_object"]:
        category = foreground["category"] or "Anorganik"
        return (
            True,
            category,
            f"Ada sampah {category.lower()} berdasarkan objek baru pada lantai kosong.",
            foreground["evidence"],
        )

    return False, None, None, foreground["evidence"]


def classify_waste(detections, frame):
    organic_hits = []
    anorganic_hits = []
    ignored_hits = []
    other_hits = []

    for detection in detections:
        label = detection["label"].lower()
        confidence = float(detection["confidence"])

        if label in ORGANIC_CLASSES:
            organic_hits.append((label, confidence))
        elif label in ANORGANIC_CLASSES:
            anorganic_hits.append((label, confidence))
        elif label in IGNORED_CLASSES:
            ignored_hits.append((label, confidence))
        else:
            other_hits.append((label, confidence))

    organic_score = sum(score for _, score in organic_hits)
    anorganic_score = sum(score for _, score in anorganic_hits)

    if organic_score or anorganic_score:
        if organic_score >= anorganic_score:
            category = "Organik"
            hits = organic_hits
            score = organic_score
        else:
            category = "Anorganik"
            hits = anorganic_hits
            score = anorganic_score

        evidence = ", ".join(f"{label} {score_value:.2f}" for label, score_value in hits)
        total = max(organic_score + anorganic_score, 0.01)
        confidence = round(min(0.95, max(0.55, score / total)), 2)
        return {
            "category": category,
            "description": f"{category} berdasarkan objek YOLO: {evidence}",
            "confidence": confidence,
            "source": "yolo",
            "evidence": evidence,
            "ignored": [label for label, _ in ignored_hits],
            "other": [label for label, _ in other_hits],
        }

    has_known_waste, memory_category, memory_description, memory_evidence = detect_known_waste_scene(frame)
    if has_known_waste:
        return {
            "category": memory_category,
            "description": memory_description,
            "confidence": 0.9,
            "source": "waste_scene_memory",
            "evidence": memory_evidence,
            "ignored": [label for label, _ in ignored_hits],
            "other": [label for label, _ in other_hits],
        }

    is_empty_scene, empty_evidence = detect_empty_scene(frame)
    if is_empty_scene:
        return {
            "category": "Tidak Ada Sampah",
            "description": (
                "Tidak ada sampah berdasarkan memori kamera kosong. "
                f"Konteks YOLO: tidak ada label sampah. {empty_evidence}"
            ),
            "confidence": 0.9,
            "source": "empty_scene_memory",
            "evidence": empty_evidence,
            "ignored": [label for label, _ in ignored_hits],
            "other": [label for label, _ in other_hits],
        }

    is_empty_floor, floor_evidence = looks_like_empty_floor_without_object(frame)
    if is_empty_floor:
        return {
            "category": "Tidak Ada Sampah",
            "description": (
                "Tidak ada sampah. Warna atau tekstur lantai tidak dipakai sebagai bukti sampah "
                f"tanpa objek foreground yang jelas. {floor_evidence}"
            ),
            "confidence": 0.86,
            "source": "empty_floor_guard",
            "evidence": floor_evidence,
            "ignored": [label for label, _ in ignored_hits],
            "other": [label for label, _ in other_hits],
        }

    detected_context = ignored_hits + other_hits
    context_text = ", ".join(f"{label} {score:.2f}" for label, score in detected_context[:5])
    if not context_text:
        context_text = "tidak ada label YOLO spesifik sampah"

    return {
        "category": "Tidak Ada Sampah",
        "description": (
            "Tidak ada sampah karena YOLO tidak menemukan label sampah dan memori kamera "
            f"tidak menemukan objek foreground yang jelas. Konteks YOLO: {context_text}"
        ),
        "confidence": 0.78,
        "source": "no_waste_detection_guard",
        "evidence": "warna/tekstur lantai diabaikan sebagai bukti sampah",
        "ignored": [label for label, _ in ignored_hits],
        "other": [label for label, _ in other_hits],
    }


def detect_yolo(frame, confidence_threshold=0.35, nms_threshold=0.4):
    yolo = load_yolo()
    net = yolo["net"]
    classes = yolo["classes"]
    output_layers = yolo["output_layers"]

    height, width = frame.shape[:2]
    blob = cv2.dnn.blobFromImage(frame, 1 / 255.0, (416, 416), swapRB=True, crop=False)
    net.setInput(blob)
    outputs = net.forward(output_layers)

    boxes = []
    confidences = []
    class_ids = []

    for output in outputs:
        for detection in output:
            scores = detection[5:]
            class_id = int(np.argmax(scores))
            confidence = float(scores[class_id])
            if confidence < confidence_threshold:
                continue

            center_x = int(detection[0] * width)
            center_y = int(detection[1] * height)
            box_width = int(detection[2] * width)
            box_height = int(detection[3] * height)
            x = int(center_x - box_width / 2)
            y = int(center_y - box_height / 2)

            boxes.append([x, y, box_width, box_height])
            confidences.append(confidence)
            class_ids.append(class_id)

    indices = cv2.dnn.NMSBoxes(boxes, confidences, confidence_threshold, nms_threshold)
    detections = []
    if len(indices) > 0:
        for i in np.array(indices).flatten():
            label = classes[class_ids[i]]
            detections.append(
                {
                    "label": label,
                    "confidence": round(float(confidences[i]), 3),
                    "box": boxes[i],
                }
            )

    detections.sort(key=lambda item: item["confidence"], reverse=True)
    return detections


def save_annotated_image(frame, detections):
    if not detections:
        return None

    annotated = frame.copy()
    for detection in detections:
        x, y, w, h = detection["box"]
        label = f"{detection['label']} {detection['confidence']:.2f}"
        cv2.rectangle(annotated, (x, y), (x + w, y + h), (31, 138, 91), 2)
        cv2.putText(
            annotated,
            label,
            (max(x, 0), max(y - 8, 18)),
            cv2.FONT_HERSHEY_SIMPLEX,
            0.55,
            (31, 138, 91),
            2,
            cv2.LINE_AA,
        )

    UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
    filename = f"yolo_annotated_{datetime.now().strftime('%Y%m%d_%H%M%S')}.jpg"
    path = UPLOAD_DIR / filename
    if cv2.imwrite(str(path), annotated):
        return path

    return None


def sensor_value(row):
    for field in ("kapasitas", "jarak"):
        value = row.get(field)
        if value not in (None, ""):
            return value
    return None


def get_ai_analysis(jarak, classification, detections):
    if classification.get("category") == "Tidak Ada Sampah":
        return (
            "Kamera mendeteksi area kosong tanpa sampah. Tidak perlu pengosongan, "
            "cukup lanjutkan pemantauan rutin."
        )

    if not OPENROUTER_KEY:
        return "OPENROUTER_KEY belum tersedia."

    detected_text = ", ".join(f"{d['label']} ({d['confidence']:.2f})" for d in detections[:6])
    if not detected_text:
        detected_text = "tidak ada objek dengan confidence cukup"

    prompt = (
        f"Sistem Smart Waste mendeteksi jarak/kapasitas {jarak} cm. "
        f"Kategori akhir sampah: {classification['category']}. "
        f"Detail klasifikasi: {classification['description']}. "
        f"Confidence klasifikasi: {classification['confidence']}. "
        f"Objek YOLO: {detected_text}. "
        "Berikan saran singkat dalam bahasa Indonesia: apakah tempat sampah perlu dikosongkan "
        "dan tindakan apa yang sebaiknya dilakukan. Jangan mengubah kategori organik/anorganik yang sudah diberikan."
    )

    try:
        response = requests.post(
            "https://openrouter.ai/api/v1/chat/completions",
            headers={
                "Authorization": f"Bearer {OPENROUTER_KEY}",
                "HTTP-Referer": "http://localhost",
                "Content-Type": "application/json",
            },
            data=json.dumps(
                {
                    "model": "openai/gpt-4o-mini",
                    "messages": [{"role": "user", "content": prompt}],
                }
            ),
            timeout=20,
        )

        if response.status_code != 200:
            return f"Error API ({response.status_code})"

        data = response.json()
        return data["choices"][0]["message"]["content"]
    except Exception as exc:
        return f"Gagal kontak AI: {exc}"


def ecoria_report_text(value):
    return str(value).replace("YOLO", "Ecoria").replace("yolo", "Ecoria")


def format_sensor_report(row, sensor_report=None):
    report = sensor_report or {}
    status = report.get("status")
    distance = report.get("distance")
    port = report.get("port")
    threshold = report.get("threshold")

    if not status:
        value = sensor_value(row)
        if value not in (None, ""):
            try:
                distance_value = float(value)
                status = "Penuh" if distance_value < 10 else "Kosong"
                distance = value
                threshold = threshold or "10"
            except (TypeError, ValueError):
                status = None

    if not status:
        return "Belum ada data sensor"

    lines = [status]
    if distance not in (None, ""):
        lines.append(f"Jarak sensor: {distance} cm")
    if threshold not in (None, ""):
        lines.append(f"Batas penuh: {threshold} cm")
    if port:
        lines.append(f"Port sensor: {port}")
    return "\n".join(lines)


def format_message(row, classification, detections, analisis, visual_path, sensor_report=None):
    waktu = row.get("waktu")
    presence = row.get("deteksi_sampah")
    if not presence:
        presence = "Ada Sampah" if classification.get("category") in {"Organik", "Anorganik"} else "Tidak Ada Sampah"

    trash_status = format_sensor_report(row, sensor_report).splitlines()[0]

    return (
        "Laporan Ecoria\n"
        f"ID: {row.get('id')}\n"
        f"Waktu: {waktu}\n\n"
        "info dari Monitor Ruangan:\n"
        f" - Class 101: {presence}\n\n"
        "info dari Monitor Tempat Sampah Ruangan:\n"
        f" - Class 101: {trash_status}"
    )


def send_telegram(message, photo_path=None):
    if not bot or not CHAT_ID:
        print("[!] Telegram token/chat id belum tersedia; pesan tidak dikirim.")
        return

    if photo_path and Path(photo_path).is_file():
        with open(photo_path, "rb") as photo:
            bot.send_photo(CHAT_ID, photo, caption="Foto Ecoria Smart Waste")

    bot.send_message(CHAT_ID, message)


def update_row_jenis(row_id, jenis):
    if not row_id:
        return

    if jenis == "Tidak Ada Sampah":
        jenis = "Kosong"
    elif jenis not in {"Organik", "Anorganik", "Kosong"}:
        return

    conn = mysql.connector.connect(**ensure_db_config())
    try:
        cursor = conn.cursor()
        cursor.execute("UPDATE monitoring SET jenis = %s WHERE id = %s", (jenis, row_id))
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


def update_row_analysis(row_id, analisis):
    if not row_id or analisis is None:
        return

    ensure_analysis_column()
    conn = mysql.connector.connect(**ensure_db_config())
    try:
        cursor = conn.cursor()
        cursor.execute("UPDATE monitoring SET analisis_ai = %s WHERE id = %s", (analisis, row_id))
        conn.commit()
    finally:
        try:
            cursor.close()
        except Exception:
            pass
        conn.close()


def process_row(row, send=True):
    frame, image_path, visual_path = read_frame_for_row(row)
    detections = detect_yolo(frame)
    classification = classify_waste(detections, frame)
    update_row_jenis(row.get("id"), classification["category"])
    annotated_path = save_annotated_image(frame, detections)
    analisis = get_ai_analysis(sensor_value(row), classification, detections)
    update_row_analysis(row.get("id"), analisis)
    message = format_message(row, classification, detections, analisis, visual_path)

    if send:
        send_telegram(message, annotated_path or image_path)

    return {
        "id": row.get("id"),
        "visual": visual_path,
        "jenis": "Kosong" if classification["category"] == "Tidak Ada Sampah" else classification["category"],
        "classification": classification,
        "detections": detections,
        "annotated": str(annotated_path.relative_to(BASE_DIR)).replace("\\", "/") if annotated_path else None,
        "analysis": analisis,
    }


def connect_db():
    return mysql.connector.connect(**ensure_db_config())


def get_latest_row():
    conn = connect_db()
    try:
        cursor = conn.cursor(dictionary=True, buffered=True)
        cursor.execute("SELECT * FROM monitoring ORDER BY id DESC LIMIT 1")
        return cursor.fetchone()
    finally:
        cursor.close()
        conn.close()


def monitor_database(interval=3):
    last_processed_id = 0
    print("[*] Monitor Smart Waste + YOLO aktif...")

    while True:
        conn = None
        cursor = None
        try:
            conn = connect_db()
            cursor = conn.cursor(dictionary=True, buffered=True)

            if last_processed_id == 0:
                cursor.execute("SELECT MAX(id) AS max_id FROM monitoring")
                row = cursor.fetchone()
                last_processed_id = row["max_id"] if row and row["max_id"] else 0
                print(f"[*] Terhubung. Menunggu data baru... (ID terakhir: {last_processed_id})")

            while True:
                conn.commit()
                cursor.execute(
                    "SELECT * FROM monitoring WHERE id > %s ORDER BY id ASC LIMIT 1",
                    (last_processed_id,),
                )
                new_data = cursor.fetchone()

                if new_data:
                    current_id = new_data["id"]
                    print(f"[!] Data baru terdeteksi. ID: {current_id}")
                    try:
                        result = process_row(new_data, send=True)
                        print("[OK] YOLO selesai:", json.dumps(result, ensure_ascii=False)[:500])
                    except Exception as exc:
                        print(f"[!] Gagal proses ID {current_id}: {exc}")
                    finally:
                        last_processed_id = current_id

                time.sleep(interval)
        except Exception as exc:
            print(f"[!] Error monitor: {exc}. Reconnect dalam 5 detik...")
            time.sleep(5)
        finally:
            if cursor:
                cursor.close()
            if conn and conn.is_connected():
                conn.close()


def main():
    parser = argparse.ArgumentParser(description="Bridge Smart Waste dengan YOLO dan AI.")
    parser.add_argument("--process-latest", action="store_true", help="Proses data monitoring terbaru lalu keluar.")
    parser.add_argument("--no-telegram", action="store_true", help="Jangan kirim pesan Telegram saat mode process-latest.")
    parser.add_argument("--test-yolo", help="Tes YOLO pada path gambar tertentu lalu keluar.")
    args = parser.parse_args()

    if args.test_yolo:
        image = cv2.imread(args.test_yolo)
        if image is None:
            raise SystemExit(f"Gambar tidak bisa dibaca: {args.test_yolo}")
        print(json.dumps(detect_yolo(image), ensure_ascii=False, indent=2))
        return

    if args.process_latest:
        row = get_latest_row()
        if not row:
            raise SystemExit("Belum ada data monitoring.")
        result = process_row(row, send=not args.no_telegram)
        print(json.dumps(result, ensure_ascii=False, indent=2, default=str))
        return

    monitor_database()


if __name__ == "__main__":
    main()
