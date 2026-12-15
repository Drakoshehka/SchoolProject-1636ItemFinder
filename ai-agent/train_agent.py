"""
Скрипт офлайн-обучения и экспорта автономного ИИ-агента для сайта
«Бюро находок • ГБОУ Школа № 1636».

Использование:
  python3 train_agent.py                       # обучение на реальных фото из dataset/train/
  python3 train_agent.py --generate-synthetic  # генерация отладочных синтетических изображений
  python3 train_agent.py --force-export        # принудительный экспорт даже на синтетике
"""
import argparse
import json
import os
import random
import re
import numpy as np
from PIL import Image, ImageDraw

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
DATASET_DIR = os.path.join(BASE_DIR, "dataset", "train")
CATALOG_PATH = os.path.join(BASE_DIR, "dataset", "items_catalog.json")
OUTPUT_JS = os.path.join(BASE_DIR, "ai_agent.js")

RANDOM_SEED = 42

PALETTES = [
    (40, 90, 210),    # синий
    (205, 55, 65),    # красный
    (45, 160, 95),    # зеленый
    (35, 38, 45),     # черный
    (120, 75, 200),   # фиолетовый
    (230, 165, 45),   # желтый/оранжевый
    (130, 95, 65),    # коричневый
]

ORIENTATION_INVARIANT_CLASSES = {
    "pen", "pencil_case", "keys", "scarf_gloves", "calculator", "phone", "textbook", "shoes"
}


def generate_synthetic_dataset(classes):
    os.makedirs(DATASET_DIR, exist_ok=True)
    rng = random.Random(RANDOM_SEED)
    for cls in classes:
        cls_id = cls["id"]
        cls_dir = os.path.join(DATASET_DIR, cls_id)
        os.makedirs(cls_dir, exist_ok=True)
        existing = [
            f for f in os.listdir(cls_dir)
            if f.startswith("synthetic_") and f.lower().endswith((".png", ".jpg", ".jpeg", ".webp"))
        ]
        if len(existing) >= 20:
            continue

        for i in range(20):
            bg_val = rng.randint(215, 245)
            img = Image.new("RGB", (224, 224), (bg_val, bg_val - rng.randint(0, 8), bg_val - rng.randint(0, 10)))
            draw = ImageDraw.Draw(img)
            color = rng.choice(PALETTES)

            if cls_id == "textbook":
                x0, y0 = rng.randint(42, 55), rng.randint(20, 32)
                x1, y1 = x0 + rng.randint(115, 130), y0 + rng.randint(160, 175)
                draw.rectangle([x0, y0, x1, y1], fill=color, outline=(30, 30, 30), width=2)
                draw.rectangle([x0 + 12, y0 + 18, x1 - 12, y0 + 48], fill=(245, 245, 245))
            elif cls_id == "pencil_case":
                x0, y0 = rng.randint(20, 35), rng.randint(72, 85)
                x1, y1 = x0 + rng.randint(150, 170), y0 + rng.randint(52, 68)
                draw.rounded_rectangle([x0, y0, x1, y1], radius=16, fill=color)
                draw.line([x0 + 10, y0 + 12, x1 - 10, y0 + 12], fill=(230, 230, 230), width=3)
            elif cls_id == "calculator":
                x0, y0 = rng.randint(52, 62), rng.randint(28, 38)
                x1, y1 = x0 + 105, y0 + 150
                draw.rounded_rectangle([x0, y0, x1, y1], radius=10, fill=(45, 50, 60))
                draw.rectangle([x0 + 12, y0 + 14, x1 - 12, y0 + 44], fill=(175, 225, 195))
            elif cls_id == "water_bottle":
                cx = rng.randint(102, 122)
                draw.rectangle([cx - 14, 24, cx + 14, 46], fill=(60, 65, 75))
                draw.rounded_rectangle([cx - 32, 46, cx + 32, 195], radius=18, fill=color)
            elif cls_id == "phone":
                x0, y0 = rng.randint(68, 78), rng.randint(24, 34)
                x1, y1 = x0 + 76, y0 + 158
                draw.rounded_rectangle([x0, y0, x1, y1], radius=12, fill=(25, 28, 34))
                draw.rounded_rectangle([x0 + 6, y0 + 10, x1 - 6, y1 - 12], radius=8, fill=(45, 65, 95))
            elif cls_id == "pen":
                y_mid = rng.randint(100, 124)
                x0 = rng.randint(24, 38)
                x1 = x0 + rng.randint(145, 165)
                draw.rounded_rectangle([x0, y_mid - 7, x1 - 18, y_mid + 7], radius=5, fill=color)
            elif cls_id == "headphones":
                draw.arc([54, 42, 170, 160], start=180, end=360, fill=color, width=10)
                draw.ellipse([44, 104, 76, 152], fill=color)
                draw.ellipse([148, 104, 180, 152], fill=color)
            elif cls_id == "shoes":
                draw.polygon([(38, 138), (85, 90), (145, 118), (185, 128), (185, 154), (38, 154)], fill=color)
            elif cls_id == "hat":
                draw.chord([54, 52, 170, 168], start=180, end=360, fill=color)
                draw.rounded_rectangle([50, 112, 174, 146], radius=10, fill=color)
            elif cls_id == "outerwear":
                draw.polygon([(74, 48), (150, 48), (192, 92), (174, 114), (154, 94), (154, 178), (70, 178), (70, 94), (50, 114), (32, 92)], fill=color)
            elif cls_id == "scarf_gloves":
                draw.rounded_rectangle([32, 76, 192, 114], radius=14, fill=color)
            elif cls_id == "backpack":
                draw.rounded_rectangle([58, 46, 166, 184], radius=24, fill=color)
            else:
                draw.ellipse([72, 55, 118, 101], outline=(160, 165, 175), width=6)
                draw.rounded_rectangle([54, 100, 92, 146], radius=8, fill=color)

            img.save(os.path.join(cls_dir, f"synthetic_{i+1:02d}.png"))


def extract_features_from_rgb(rgb_arr):
    """
    Извлечение 21 визуального признака (согласовано с analyzeImagePixels в браузере).
    """
    size = 224
    arr = rgb_arr.astype(np.float32)

    patches = []
    for k in (8, 72, 144, 206):
        patches.append(np.median(arr[0:8, k:k + 8].reshape(-1, 3), axis=0))
        patches.append(np.median(arr[size - 8:size, k:k + 8].reshape(-1, 3), axis=0))
    for k in (64, 144):
        patches.append(np.median(arr[k:k + 8, 0:8].reshape(-1, 3), axis=0))
        patches.append(np.median(arr[k:k + 8, size - 8:size].reshape(-1, 3), axis=0))
    patches = np.array(patches, dtype=np.float32)

    border = np.concatenate([arr[0, ::4], arr[size - 1, ::4], arr[::4, 0], arr[::4, size - 1]], axis=0)
    bg = np.median(border, axis=0)
    bg_luma = float(bg.mean())
    border_std = float(border.mean(axis=1).std())

    min_border_diff = np.abs(arr[:, :, None, :] - patches[None, None, :, :]).sum(axis=3).min(axis=2)

    c_norm = arr / 255.0
    c_max = c_norm.max(axis=2)
    c_min = c_norm.min(axis=2)
    c_delta = c_max - c_min
    sat_full = np.where(c_max > 0, c_delta / np.maximum(c_max, 1e-6), 0.0)
    bg_sat = float(np.median(np.concatenate([
        sat_full[0, ::4], sat_full[size - 1, ::4], sat_full[::4, 0], sat_full[::4, size - 1]
    ])))

    grad = np.zeros((size, size), dtype=np.float32)
    grad[:, 1:] += np.abs(arr[:, 1:] - arr[:, :-1]).sum(axis=2)
    grad[1:, :] += np.abs(arr[1:, :] - arr[:-1, :]).sum(axis=2)

    is_uniform_light_bg = (bg_luma > 185.0) and (bg_sat < 0.18) and (border_std < 22.0)
    diff_thresh = 22.0 if is_uniform_light_bg else 42.0
    grad_thresh = 24.0 if is_uniform_light_bg else 44.0
    sat_thresh = 0.12 if is_uniform_light_bg else 0.18

    raw_mask = (min_border_diff > diff_thresh) | ((bg_sat < 0.16) & (sat_full > sat_thresh)) | (grad > grad_thresh)

    m_int = raw_mask.astype(np.int32)
    padded = np.pad(m_int, 1, mode="constant", constant_values=0)
    nbrs = (
        padded[:-2, :-2] + padded[:-2, 1:-1] + padded[:-2, 2:] +
        padded[1:-1, :-2] + padded[1:-1, 2:] +
        padded[2:, :-2] + padded[2:, 1:-1] + padded[2:, 2:]
    )
    clean_mask = raw_mask & (nbrs >= 2)

    cm = clean_mask.astype(np.int32)
    cp = np.pad(cm, 1, mode="constant", constant_values=0)
    dilated = (cp[1:-1, 1:-1] | cp[:-2, 1:-1] | cp[2:, 1:-1] | cp[1:-1, :-2] | cp[1:-1, 2:]) > 0
    dp = np.pad(dilated.astype(np.int32), 1, mode="constant", constant_values=0)
    mask = (dp[1:-1, 1:-1] & dp[:-2, 1:-1] & dp[2:, 1:-1] & dp[1:-1, :-2] & dp[1:-1, 2:]) > 0

    ys, xs = np.where(mask)
    fg_count = int(mask.sum())
    if fg_count > 30 and len(xs) > 0 and len(ys) > 0:
        w = max(1, int(xs.max() - xs.min()))
        h = max(1, int(ys.max() - ys.min()))
        raw_aspect = min(10.0, max(0.1, float(w) / float(h)))

        pts = np.column_stack([xs, ys]).astype(np.float32)
        centered = pts - pts.mean(axis=0)
        cov = (centered.T @ centered) / float(max(1, fg_count - 1))
        eigvals, eigvecs = np.linalg.eigh(cov)
        l_min = max(1e-3, float(eigvals[0]))
        l_maj = max(l_min, float(eigvals[1]))
        elongation = min(15.0, float(np.sqrt(l_maj / l_min)))

        proj = centered @ eigvecs
        min_w = max(1.0, float(proj[:, 0].max() - proj[:, 0].min()))
        maj_l = max(1.0, float(proj[:, 1].max() - proj[:, 1].min()))
        oriented_aspect = min(15.0, maj_l / min_w)
        thickness_ratio = min(1.0, min_w / float(size))
        oriented_fill = min(1.0, float(fg_count) / (maj_l * min_w))
    else:
        raw_aspect = 1.0
        elongation = 1.0
        oriented_aspect = 1.0
        thickness_ratio = 0.5
        oriented_fill = 0.0
    fill_ratio = float(fg_count) / float(size * size)

    center = arr[36:188, 36:188]
    sat_mean = float(sat_full[36:188, 36:188].mean())
    val_mean = float(c_max[36:188, 36:188].mean())
    color_std = float(center.std()) / 128.0

    g_diff = np.abs(center[:, 1:, 0] - center[:, :-1, 0]) + \
             np.abs(center[:, 1:, 1] - center[:, :-1, 1]) + \
             np.abs(center[:, 1:, 2] - center[:, :-1, 2])
    edge_density = float((g_diff > 65.0).sum()) / float(center.shape[0] * center.shape[1])

    m_f = mask.astype(np.float32)
    if fg_count > 30:
        horiz_sym = 1.0 - float(np.abs(m_f - np.fliplr(m_f)).sum()) / float(2.0 * fg_count)
        vert_sym = 1.0 - float(np.abs(m_f - np.flipud(m_f)).sum()) / float(2.0 * fg_count)
    else:
        horiz_sym = 0.5
        vert_sym = 0.5

    grid = []
    step = size // 3
    for gy in range(3):
        y0 = gy * step
        y1 = (gy + 1) * step if gy < 2 else size
        for gx in range(3):
            x0 = gx * step
            x1 = (gx + 1) * step if gx < 2 else size
            cell = m_f[y0:y1, x0:x1]
            grid.append(float(cell.mean()))

    return np.array(
        [
            raw_aspect, elongation, oriented_aspect, thickness_ratio,
            fill_ratio, oriented_fill, edge_density, sat_mean, val_mean,
            color_std, horiz_sym, vert_sym
        ] + grid,
        dtype=np.float32
    )


def load_image_rgb(img_path):
    """Загрузка с сохранением пропорций (letterbox-padding до 224x224)."""
    try:
        with Image.open(img_path) as im:
            rgb = im.convert("RGB")
            iw, ih = rgb.size
            size = 224
            scale = min(size / max(1, iw), size / max(1, ih))
            dw = max(1, int(round(iw * scale)))
            dh = max(1, int(round(ih * scale)))
            resized = rgb.resize((dw, dh), Image.Resampling.BILINEAR)
            canvas = Image.new("RGB", (size, size), (241, 245, 249))
            canvas.paste(resized, ((size - dw) // 2, (size - dh) // 2))
            return np.array(canvas, dtype=np.uint8)
    except Exception:
        return None


def predict_mlp(X_norm, W1, b1, W2, b2):
    z1 = X_norm @ W1 + b1
    a1 = np.maximum(0.0, z1)
    z2 = a1 @ W2 + b2
    return z2.argmax(axis=1)


def compute_metrics(y_true, y_pred, class_ids):
    num_classes = len(class_ids)
    cm = np.zeros((num_classes, num_classes), dtype=np.int32)
    for t, p in zip(y_true, y_pred):
        cm[t, p] += 1

    acc = 100.0 * float((y_true == y_pred).sum()) / float(max(1, len(y_true)))
    per_class = []
    for c in range(num_classes):
        tp = int(cm[c, c])
        fp = int(cm[:, c].sum() - tp)
        fn = int(cm[c, :].sum() - tp)
        prec = tp / float(tp + fp) if (tp + fp) > 0 else 0.0
        rec = tp / float(tp + fn) if (tp + fn) > 0 else 0.0
        f1 = (2 * prec * rec / (prec + rec)) if (prec + rec) > 0 else 0.0
        per_class.append({
            "class_id": class_ids[c],
            "precision": round(prec, 4),
            "recall": round(rec, 4),
            "f1": round(f1, 4),
            "support": int(cm[c, :].sum()),
        })
    return round(acc, 2), per_class, cm


def train_mlp(X_train, y_train, X_val, y_val, num_classes, sample_weights=None, hidden_dim=48, epochs=900, lr=0.025, l2=2e-3):
    rng = np.random.default_rng(RANDOM_SEED)
    in_dim = X_train.shape[1]
    W1 = rng.normal(0, np.sqrt(2.0 / in_dim), size=(in_dim, hidden_dim)).astype(np.float32)
    b1 = np.zeros(hidden_dim, dtype=np.float32)
    W2 = rng.normal(0, np.sqrt(2.0 / hidden_dim), size=(hidden_dim, num_classes)).astype(np.float32)
    b2 = np.zeros(num_classes, dtype=np.float32)

    params = [W1, b1, W2, b2]
    m = [np.zeros_like(p) for p in params]
    v = [np.zeros_like(p) for p in params]
    beta1, beta2, eps = 0.9, 0.999, 1e-8

    n = X_train.shape[0]
    y_onehot = np.zeros((n, num_classes), dtype=np.float32)
    y_onehot[np.arange(n), y_train] = 1.0

    if sample_weights is None:
        w = np.ones((n, 1), dtype=np.float32) / float(n)
    else:
        sw = sample_weights.astype(np.float32).reshape(-1, 1)
        w = sw / float(sw.sum())

    best_val_acc = -1.0
    best_weights = None

    for epoch in range(1, epochs + 1):
        z1 = X_train @ W1 + b1
        a1 = np.maximum(0.0, z1)
        z2 = a1 @ W2 + b2
        z2_shift = z2 - z2.max(axis=1, keepdims=True)
        exp_z = np.exp(z2_shift)
        probs = exp_z / exp_z.sum(axis=1, keepdims=True)

        dz2 = (probs - y_onehot) * w
        dW2 = a1.T @ dz2 + l2 * W2
        db2 = dz2.sum(axis=0)
        da1 = dz2 @ W2.T
        dz1 = da1 * (z1 > 0).astype(np.float32)
        dW1 = X_train.T @ dz1 + l2 * W1
        db1 = dz1.sum(axis=0)

        grads = [dW1, db1, dW2, db2]
        for idx, (p, g) in enumerate(zip(params, grads)):
            m[idx] = beta1 * m[idx] + (1.0 - beta1) * g
            v[idx] = beta2 * v[idx] + (1.0 - beta2) * (g * g)
            m_hat = m[idx] / (1.0 - beta1 ** epoch)
            v_hat = v[idx] / (1.0 - beta2 ** epoch)
            p -= lr * m_hat / (np.sqrt(v_hat) + eps)

        if epoch % 50 == 0 and len(y_val) > 0:
            val_preds = predict_mlp(X_val, W1, b1, W2, b2)
            val_acc = float((val_preds == y_val).sum()) / float(len(y_val))
            if val_acc >= best_val_acc:
                best_val_acc = val_acc
                best_weights = (W1.copy(), b1.copy(), W2.copy(), b2.copy())

    if best_weights is not None:
        return best_weights
    return W1, b1, W2, b2


def export_model_to_js(model_payload):
    if model_payload["featureDim"] != 21 or len(model_payload["classes"]) != 13:
        raise ValueError("Несовместимая размерность признаков или количество классов")
    if not os.path.exists(OUTPUT_JS):
        raise FileNotFoundError(f"Не найден целевой файл {OUTPUT_JS}")

    with open(OUTPUT_JS, "r", encoding="utf-8") as f:
        js_text = f.read()

    model_json = json.dumps(model_payload, ensure_ascii=False, indent=2)
    new_header = (
        f"// Автоматически сгенерировано скриптом ai-agent/train_agent.py\n"
        f"// Архитектура: {model_payload['architecture']} • Test accuracy: {model_payload['accuracy']}% "
        f"(train={model_payload['trainedSamples']}, test={model_payload['testSamples']}, режим={model_payload['datasetMode']})\n\n"
        f"window.SCHOOL_AI_MODEL = {model_json};"
    )

    pattern = re.compile(
        r"^//.*?window\.SCHOOL_AI_MODEL\s*=\s*\{.*?\};",
        re.DOTALL
    )
    if not pattern.search(js_text):
        raise RuntimeError("Не удалось найти блок window.SCHOOL_AI_MODEL в ai_agent.js")

    updated = pattern.sub(lambda _: new_header, js_text, count=1)
    with open(OUTPUT_JS, "w", encoding="utf-8") as f:
        f.write(updated)


def train(generate_synthetic=False, force_export=False):
    with open(CATALOG_PATH, "r", encoding="utf-8") as f:
        catalog = json.load(f)

    classes = catalog["classes"]
    class_ids = [c["id"] for c in classes]

    if generate_synthetic:
        generate_synthetic_dataset(classes)

    if not os.path.isdir(DATASET_DIR):
        print(f"Директория датасета не найдена: {DATASET_DIR}")
        print("Обучение отменено. Добавьте реальные фото в dataset/train/<class_id>/ или используйте --generate-synthetic для отладки.")
        return

    rng = random.Random(RANDOM_SEED)
    train_groups, val_groups, test_groups = [], [], []
    real_total = 0
    synth_total = 0

    for idx, cls_id in enumerate(class_ids):
        cls_dir = os.path.join(DATASET_DIR, cls_id)
        if not os.path.isdir(cls_dir):
            continue
        files = sorted([
            f for f in os.listdir(cls_dir)
            if f.lower().endswith((".png", ".jpg", ".jpeg", ".webp"))
        ])
        real_files = [f for f in files if not f.startswith(("sample_", "synthetic_"))]
        synth_files = [f for f in files if f.startswith(("sample_", "synthetic_"))]

        if real_files:
            selected = [(os.path.join(cls_dir, f), False) for f in real_files]
            real_total += len(real_files)
        else:
            selected = [(os.path.join(cls_dir, f), True) for f in synth_files]
            synth_total += len(synth_files)

        rng.shuffle(selected)
        n = len(selected)
        if n == 0:
            continue
        n_test = max(1, int(round(n * 0.15))) if n >= 5 else 0
        n_val = max(1, int(round(n * 0.15))) if n >= 4 else 0
        test_slice = selected[:n_test]
        val_slice = selected[n_test:n_test + n_val]
        train_slice = selected[n_test + n_val:]

        for path, is_synth in train_slice:
            train_groups.append((path, idx, cls_id, is_synth))
        for path, is_synth in val_slice:
            val_groups.append((path, idx, cls_id, is_synth))
        for path, is_synth in test_slice:
            test_groups.append((path, idx, cls_id, is_synth))

    if len(train_groups) == 0:
        print("В dataset/train/ нет изображений для обучения. Используйте --generate-synthetic для отладки.")
        return

    if real_total > 0 and synth_total == 0:
        dataset_mode = "real"
    elif real_total > 0:
        dataset_mode = "mixed"
    else:
        dataset_mode = "synthetic"

    def expand_split(groups, augment=True):
        X_list, y_list = [], []
        for path, idx, cls_id, _ in groups:
            rgb = load_image_rgb(path)
            if rgb is None:
                continue
            if not augment:
                variants = [rgb]
            elif cls_id in ORIENTATION_INVARIANT_CLASSES:
                variants = [rgb, np.rot90(rgb, 1), np.rot90(rgb, 2), np.rot90(rgb, 3), np.fliplr(rgb)]
            else:
                variants = [rgb, np.fliplr(rgb)]
            for v in variants:
                X_list.append(extract_features_from_rgb(v))
                y_list.append(idx)
        return np.array(X_list, dtype=np.float32), np.array(y_list, dtype=np.int32)

    X_train, y_train = expand_split(train_groups, augment=True)
    X_val, y_val = expand_split(val_groups, augment=False) if val_groups else (np.empty((0, 21), dtype=np.float32), np.empty((0,), dtype=np.int32))
    X_test, y_test = expand_split(test_groups, augment=False) if test_groups else (np.empty((0, 21), dtype=np.float32), np.empty((0,), dtype=np.int32))

    mean = X_train.mean(axis=0)
    std = np.where(X_train.std(axis=0) < 1e-6, 1.0, X_train.std(axis=0))
    X_train_n = np.clip((X_train - mean) / std, -6.0, 6.0)
    X_val_n = np.clip((X_val - mean) / std, -6.0, 6.0) if len(X_val) > 0 else X_val
    X_test_n = np.clip((X_test - mean) / std, -6.0, 6.0) if len(X_test) > 0 else X_test

    class_counts = np.bincount(y_train, minlength=len(class_ids)).astype(np.float32)
    inv_counts = np.where(class_counts > 0, 1.0 / class_counts, 0.0)
    sample_weights = inv_counts[y_train]

    W1, b1, W2, b2 = train_mlp(
        X_train_n, y_train, X_val_n, y_val,
        len(class_ids), sample_weights=sample_weights
    )

    if len(y_test) > 0:
        test_preds = predict_mlp(X_test_n, W1, b1, W2, b2)
        test_acc, per_class, cm = compute_metrics(y_test, test_preds, class_ids)
    else:
        test_acc, per_class, cm = 0.0, [], np.zeros((len(class_ids), len(class_ids)), dtype=np.int32)

    print(f"Режим датасета: {dataset_mode} (реальных фото: {real_total}, синтетических: {synth_total})")
    print(f"Разделение по исходным фото -> train: {len(train_groups)}, val: {len(val_groups)}, test: {len(test_groups)}")
    print(f"Test accuracy (независимая выборка): {test_acc}%")
    for row in per_class:
        print(f"  {row['class_id']:15s} | P={row['precision']:.2f} R={row['recall']:.2f} F1={row['f1']:.2f} (n={row['support']})")
    print("Confusion matrix:\n", cm)

    if dataset_mode == "synthetic" and not force_export:
        print("ВНИМАНИЕ: Экспорт в ai_agent.js пропущен, т.к. использовались только синтетические изображения. Передайте --force-export при необходимости.")
        return

    model_payload = {
        "architecture": f"MLP-{X_train.shape[1]}-48-{len(class_ids)}",
        "accuracy": test_acc,
        "datasetMode": dataset_mode,
        "trainedSamples": int(len(y_train)),
        "testSamples": int(len(y_test)),
        "featureDim": int(X_train.shape[1]),
        "mean": [round(float(v), 6) for v in mean],
        "std": [round(float(v), 6) for v in std],
        "W1": [[round(float(v), 6) for v in row] for row in W1],
        "b1": [round(float(v), 6) for v in b1],
        "W2": [[round(float(v), 6) for v in row] for row in W2],
        "b2": [round(float(v), 6) for v in b2],
        "classes": classes,
    }
    export_model_to_js(model_payload)
    print(f"Модель успешно экспортирована в {OUTPUT_JS}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Обучение MLP для Шерлока 1636")
    parser.add_argument("--generate-synthetic", action="store_true", help="Сгенерировать синтетические изображения для отладки")
    parser.add_argument("--force-export", action="store_true", help="Разрешить экспорт даже при обучении только на синтетике")
    args = parser.parse_args()
    train(generate_synthetic=args.generate_synthetic, force_export=args.force_export)
