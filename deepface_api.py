from flask import Flask, request, jsonify
from flask_cors import CORS
from deepface import DeepFace
import cv2
import numpy as np
import base64
import tempfile
import threading
import re
import os


def load_dotenv_file(path=".env"):
    if not os.path.isfile(path):
        return
    with open(path, "r", encoding="utf-8") as f:
        for raw in f:
            line = raw.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            k, v = line.split("=", 1)
            k = k.strip()
            v = v.strip().strip('"').strip("'")
            if k and k not in os.environ:
                os.environ[k] = v


load_dotenv_file()

app = Flask(__name__)
CORS(app)

MODEL_NAME = os.environ.get("DEEPFACE_MODEL", "Facenet512")
DEFAULT_THRESHOLDS = {
    "Facenet512": 0.35,
    "ArcFace": 0.60,
    "VGG-Face": 0.40,
    "Facenet": 0.38,
}
DISTANCE_THRESHOLD = float(
    os.environ.get("DISTANCE_THRESHOLD", DEFAULT_THRESHOLDS.get(MODEL_NAME, 0.38))
)
FACES_DIR = "faces"
MODEL_READY = False
MODEL_ERROR = None


def prewarm_model():
    global MODEL_READY, MODEL_ERROR
    try:
        print(f"[DeepFace] Pre-loading model '{MODEL_NAME}'...")
        DeepFace.build_model(MODEL_NAME)
        MODEL_READY = True
        print(f"[DeepFace] Model '{MODEL_NAME}' ready (threshold={DISTANCE_THRESHOLD}).")
    except Exception as exc:
        MODEL_ERROR = str(exc)
        print(f"[DeepFace] Pre-load error: {exc}")


threading.Thread(target=prewarm_model, daemon=True).start()


def save_temp_image(img: np.ndarray) -> str:
    fd, path = tempfile.mkstemp(suffix=".jpg")
    cv2.imwrite(path, img)
    os.close(fd)
    return path


def decode_base64_image(b64_str: str) -> np.ndarray:
    if "," in b64_str:
        b64_str = b64_str.split(",", 1)[1]
    img_data = base64.b64decode(b64_str)
    nparr = np.frombuffer(img_data, np.uint8)
    img = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
    if img is None:
        raise ValueError("Gagal decode gambar.")
    return img


def count_face_images() -> int:
    if not os.path.isdir(FACES_DIR):
        return 0
    return sum(
        1
        for name in os.listdir(FACES_DIR)
        if name.lower().endswith((".jpg", ".jpeg", ".png"))
    )


def parse_identity_filename(filename: str):
    base = os.path.splitext(os.path.basename(filename))[0]
    parts = base.split("_")
    nim = parts[0] if parts else None
    if len(parts) > 1:
        raw_name = "_".join(parts[1:])
        raw_name = re.sub(r"__\d+$", "", raw_name)
        name = raw_name.replace("_", " ").strip() or "Nama tidak diketahui"
    else:
        name = "Nama tidak diketahui"
    return nim, name


@app.route("/health", methods=["GET"])
def health():
    return jsonify({
        "status": "ok",
        "model": MODEL_NAME,
        "model_ready": MODEL_READY,
        "threshold": DISTANCE_THRESHOLD,
        "registered_faces": count_face_images(),
        "error": MODEL_ERROR,
    })


@app.route("/validate-face", methods=["POST"])
def validate_face():
    temp_img_path = None
    try:
        data = request.json
        if not data or "image" not in data:
            return jsonify({"valid": False, "face_count": 0, "message": "Gambar tidak ditemukan."}), 400

        img = decode_base64_image(data["image"])
        temp_img_path = save_temp_image(img)

        try:
            faces = DeepFace.extract_faces(
                img_path=temp_img_path,
                detector_backend="opencv",
                enforce_detection=True,
                align=False,
            )
        except ValueError:
            return jsonify({
                "valid": False,
                "face_count": 0,
                "message": "Wajah tidak terdeteksi. Pastikan wajah menghadap kamera dengan cahaya cukup.",
            })

        # Filter noise kecil
        valid_faces = [
            f for f in faces
            if f.get("facial_area", {}).get("w", 0) >= 40 and f.get("facial_area", {}).get("h", 0) >= 40
        ]

        if len(valid_faces) == 0:
            return jsonify({
                "valid": False,
                "face_count": 0,
                "message": "Wajah terlalu kecil atau kurang jelas. Dekatkan sedikit ke kamera.",
            })
        if len(valid_faces) > 1:
            return jsonify({
                "valid": False,
                "face_count": len(valid_faces),
                "message": f"Terdeteksi {len(valid_faces)} wajah. Pastikan hanya 1 orang di depan kamera.",
            })

        return jsonify({
            "valid": True,
            "face_count": 1,
            "message": "1 wajah terdeteksi dengan jelas.",
        })
    except Exception as e:
        return jsonify({"valid": False, "face_count": 0, "message": str(e)}), 500
    finally:
        if temp_img_path and os.path.exists(temp_img_path):
            os.remove(temp_img_path)


@app.route("/verify", methods=["POST"])
def verify():
    temp_img_path = None
    try:
        data = request.json
        if not data or "image" not in data:
            return jsonify({"status": "error", "message": "Image not found in request"}), 400

        img = decode_base64_image(data["image"])
        img = cv2.resize(img, (320, 320))
        temp_img_path = save_temp_image(img)

        faces_detected = DeepFace.extract_faces(
            img_path=temp_img_path,
            detector_backend="opencv",
            enforce_detection=False,
            align=False,
        )

        if faces_detected:
            for face in faces_detected:
                fa = face.get("facial_area", {})
                x, y, w, h = fa.get("x", 0), fa.get("y", 0), fa.get("w", 0), fa.get("h", 0)
                if w > 0 and h > 0:
                    cv2.rectangle(img, (x, y), (x + w, y + h), (16, 185, 129), 2)

        _, buffer = cv2.imencode(".jpg", img)
        img_with_frame = base64.b64encode(buffer).decode("utf-8")

        if count_face_images() == 0:
            return jsonify({
                "status": "not_found",
                "framed_image": img_with_frame,
                "message": "Belum ada foto wajah mahasiswa terdaftar di folder faces/.",
            })

        result = DeepFace.find(
            img_path=temp_img_path,
            db_path=f"{FACES_DIR}/",
            detector_backend="opencv",
            model_name=MODEL_NAME,
            distance_metric="cosine",
            enforce_detection=False,
            silent=True,
        )

        best_identity_nim = None
        best_identity_name = None
        best_score = 1.0

        for df in result:
            if not df.empty:
                top = df.iloc[0]
                dist = float(top["distance"])
                if dist < best_score:
                    best_score = dist
                    best_identity_nim, best_identity_name = parse_identity_filename(top["identity"])

        if best_identity_nim and best_score <= DISTANCE_THRESHOLD:
            return jsonify({
                "status": "success",
                "identity": best_identity_nim,
                "name": best_identity_name,
                "score": float(best_score),
                "model": MODEL_NAME,
                "framed_image": img_with_frame,
            })

        message = "Wajah tidak terdaftar atau tidak cocok."
        if best_identity_nim:
            message = f"Wajah terdeteksi, namun tingkat kemiripan belum mencukupi (Skor: {best_score:.2f})."

        return jsonify({
            "status": "not_found",
            "framed_image": img_with_frame,
            "model": MODEL_NAME,
            "message": message,
        })

    except Exception as e:
        return jsonify({"status": "error", "message": str(e)}), 500
    finally:
        if temp_img_path and os.path.exists(temp_img_path):
            os.remove(temp_img_path)


if __name__ == "__main__":
    port = int(os.environ.get("PORT", 5001))
    debug = os.environ.get("FLASK_DEBUG", "0") == "1"
    app.run(host="0.0.0.0", port=port, debug=debug)
