"""
Скрипт обучения и экспорта автономного ИИ-агента для сайта «Бюро находок • ГБОУ Школа № 1636».
Запуск: python3 train_agent.py
"""
import json
import os
import random
import cv2
import numpy as np
from PIL import Image, ImageDraw

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
DATASET_DIR = os.path.join(BASE_DIR, "dataset", "train")
CATALOG_PATH = os.path.join(BASE_DIR, "dataset", "items_catalog.json")
OUTPUT_JS = os.path.join(BASE_DIR, "ai_agent.js")

RANDOM_SEED = 42
random.seed(RANDOM_SEED)
np.random.seed(RANDOM_SEED)

PALETTES = [
    (40, 90, 210),    # синий
    (205, 55, 65),    # красный
    (45, 160, 95),    # зеленый
    (35, 38, 45),     # черный
    (120, 75, 200),   # фиолетовый
    (230, 165, 45),   # желтый/оранжевый
    (130, 95, 65),    # коричневый
]


def ensure_sample_dataset(classes):
    os.makedirs(DATASET_DIR, exist_ok=True)
    for cls in classes:
        cls_id = cls["id"]
        cls_dir = os.path.join(DATASET_DIR, cls_id)
        os.makedirs(cls_dir, exist_ok=True)
        existing = [f for f in os.listdir(cls_dir) if f.lower().endswith((".png", ".jpg", ".jpeg"))]
        if len(existing) >= 20:
            continue

        for i in range(20):
            bg_val = random.randint(215, 245)
            img = Image.new("RGB", (224, 224), (bg_val, bg_val - random.randint(0, 8), bg_val - random.randint(0, 10)))
            draw = ImageDraw.Draw(img)
            color = random.choice(PALETTES)

            if cls_id == "textbook":
                # Вертикальная книга с обложкой и заголовком
                x0, y0 = random.randint(42, 55), random.randint(20, 32)
                x1, y1 = x0 + random.randint(115, 130), y0 + random.randint(160, 175)
                draw.rectangle([x0, y0, x1, y1], fill=color, outline=(30, 30, 30), width=2)
                draw.rectangle([x0 + 12, y0 + 18, x1 - 12, y0 + 48], fill=(245, 245, 245))
                draw.rectangle([x0 + 16, y0 + 62, x1 - 16, y1 - 24], fill=(min(255, color[0] + 40), min(255, color[1] + 40), min(255, color[2] + 40)))
            elif cls_id == "pencil_case":
                # Горизонтальный вытянутый пенал
                x0, y0 = random.randint(20, 35), random.randint(72, 85)
                x1, y1 = x0 + random.randint(150, 170), y0 + random.randint(52, 68)
                draw.rounded_rectangle([x0, y0, x1, y1], radius=16, fill=color)
                draw.line([x0 + 10, y0 + 12, x1 - 10, y0 + 12], fill=(230, 230, 230), width=3)
            elif cls_id == "calculator":
                # Прямоугольник с экраном и сеткой кнопок
                x0, y0 = random.randint(52, 62), random.randint(28, 38)
                x1, y1 = x0 + 105, y0 + 150
                draw.rounded_rectangle([x0, y0, x1, y1], radius=10, fill=(45, 50, 60))
                draw.rectangle([x0 + 12, y0 + 14, x1 - 12, y0 + 44], fill=(175, 225, 195))
                for r in range(4):
                    for c in range(4):
                        bx = x0 + 14 + c * 21
                        by = y0 + 58 + r * 20
                        draw.rectangle([bx, by, bx + 14, by + 13], fill=(180, 185, 195))
            elif cls_id == "water_bottle":
                # Вытянутая вертикальная бутылка с горлышком
                cx = random.randint(102, 122)
                draw.rectangle([cx - 14, 24, cx + 14, 46], fill=(60, 65, 75))
                draw.rounded_rectangle([cx - 32, 46, cx + 32, 195], radius=18, fill=color)
                draw.rectangle([cx - 32, 95, cx + 32, 130], fill=(240, 245, 250))
            elif cls_id == "phone":
                # Тонкий черный/темный прямоугольник
                x0, y0 = random.randint(68, 78), random.randint(24, 34)
                x1, y1 = x0 + 76, y0 + 158
                draw.rounded_rectangle([x0, y0, x1, y1], radius=12, fill=(25, 28, 34))
                draw.rounded_rectangle([x0 + 6, y0 + 10, x1 - 6, y1 - 12], radius=8, fill=(45, 65, 95))
            elif cls_id == "shoes":
                # Силуэт кроссовка
                draw.polygon([(38, 138), (85, 90), (145, 118), (185, 128), (185, 154), (38, 154)], fill=color)
                draw.rectangle([38, 150, 185, 165], fill=(248, 250, 252))
            else:
                # Связка ключей
                draw.ellipse([72, 55, 118, 101], outline=(160, 165, 175), width=6)
                draw.rectangle([108, 92, 162, 106], fill=(175, 180, 190))
                draw.rounded_rectangle([54, 100, 92, 146], radius=8, fill=color)

            img.save(os.path.join(cls_dir, f"sample_{i+1:02d}.png"))


def extract_features(img_path):
    bgr = cv2.imread(img_path)
    bgr = cv2.resize(bgr, (224, 224))
    hsv = cv2.cvtColor(bgr, cv2.COLOR_BGR2HSV)
    gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)

    # 1. Пропорции активной маски (отличие от фона)
    bg_est = np.median(gray[:12, :12])
    mask = np.abs(gray.astype(np.float32) - bg_est) > 18
    ys, xs = np.where(mask)
    if len(xs) > 20 and len(ys) > 20:
        w = max(1, xs.max() - xs.min())
        h = max(1, ys.max() - ys.min())
        aspect = float(w) / float(h)
        fill_ratio = float(mask.sum()) / (224.0 * 224.0)
    else:
        aspect = 1.0
        fill_ratio = 0.3

    # 2. Плотность границ (Canny)
    edges = cv2.Canny(gray, 60, 150)
    edge_density = float((edges > 0).mean())

    # 3. Насыщенность и яркость центральной области
    center_hsv = hsv[48:176, 48:176]
    sat_mean = float(center_hsv[:, :, 1].mean()) / 255.0
    val_mean = float(center_hsv[:, :, 2].mean()) / 255.0
    color_std = float(bgr[48:176, 48:176].std()) / 128.0

    return np.array([aspect, fill_ratio, edge_density, sat_mean, val_mean, color_std], dtype=np.float32)


def train():
    with open(CATALOG_PATH, "r", encoding="utf-8") as f:
        catalog = json.load(f)

    classes = catalog["classes"]
    ensure_sample_dataset(classes)

    X, y = [], []
    class_ids = [c["id"] for c in classes]

    for idx, cls_id in enumerate(class_ids):
        cls_dir = os.path.join(DATASET_DIR, cls_id)
        files = sorted([f for f in os.listdir(cls_dir) if f.lower().endswith((".png", ".jpg", ".jpeg"))])
        for fname in files:
            feat = extract_features(os.path.join(cls_dir, fname))
            X.append(feat)
            y.append(idx)

    X = np.array(X, dtype=np.float32)
    y = np.array(y, dtype=np.int32)

    mean = X.mean(axis=0)
    std = np.where(X.std(axis=0) < 1e-6, 1.0, X.std(axis=0))
    X_norm = (X - mean) / std

    centroids = []
    for idx in range(len(class_ids)):
        centroids.append(X_norm[y == idx].mean(axis=0).tolist())

    # Оценка точности на обученном наборе
    correct = 0
    for xi, yi in zip(X_norm, y):
        dists = [np.linalg.norm(xi - np.array(c)) for c in centroids]
        pred = int(np.argmin(dists))
        if pred == yi:
            correct += 1
    acc = round(100.0 * correct / len(y), 1)
    print(f"Обучено классов: {len(class_ids)}, всего изображений: {len(y)}, точность модели: {acc}%")

    model_payload = {
        "accuracy": acc,
        "trainedSamples": int(len(y)),
        "mean": [round(float(v), 6) for v in mean],
        "std": [round(float(v), 6) for v in std],
        "centroids": [[round(float(v), 6) for v in c] for c in centroids],
        "classes": classes,
    }

    js_code = f"""// Автоматически сгенерировано скриптом ai-agent/train_agent.py
// Точность на локальном датасете: {acc}% ({len(y)} изображений)

window.SCHOOL_AI_MODEL = {json.dumps(model_payload, ensure_ascii=False, indent=2)};

window.SCHOOL_AI_AGENT = (function () {{
  const COLOR_REFS = [
    {{ name: "Черный", rgb: [30, 32, 38] }},
    {{ name: "Белый", rgb: [242, 244, 248] }},
    {{ name: "Серый", rgb: [135, 140, 150] }},
    {{ name: "Синий", rgb: [45, 95, 210] }},
    {{ name: "Голубой", rgb: [75, 175, 235] }},
    {{ name: "Красный", rgb: [205, 50, 60] }},
    {{ name: "Зеленый", rgb: [45, 165, 95] }},
    {{ name: "Желтый", rgb: [235, 195, 50] }},
    {{ name: "Оранжевый", rgb: [235, 125, 45] }},
    {{ name: "Фиолетовый", rgb: [130, 80, 200] }},
    {{ name: "Коричневый", rgb: [135, 90, 55] }}
  ];

  function rgbToHsv(r, g, b) {{
    r /= 255; g /= 255; b /= 255;
    const max = Math.max(r, g, b), min = Math.min(r, g, b);
    const d = max - min;
    let h = 0;
    if (d !== 0) {{
      if (max === r) h = ((g - b) / d + (g < b ? 6 : 0)) * 60;
      else if (max === g) h = ((b - r) / d + 2) * 60;
      else h = ((r - g) / d + 4) * 60;
    }}
    const s = max === 0 ? 0 : d / max;
    return [h, s, max];
  }}

  function classifyPixelColor(r, g, b) {{
    const [h, s, v] = rgbToHsv(r, g, b);
    if (v < 0.18) return "Черный";
    if (v > 0.85 && s < 0.16) return "Белый";
    if (s < 0.18) return "Серый";
    if (h >= 340 || h < 15) return "Красный";
    if (h >= 15 && h < 42) return v < 0.55 ? "Коричневый" : "Оранжевый";
    if (h >= 42 && h < 68) return "Желтый";
    if (h >= 68 && h < 165) return "Зеленый";
    if (h >= 165 && h < 205) return "Голубой";
    if (h >= 205 && h < 255) return "Синий";
    if (h >= 255 && h < 315) return "Фиолетовый";
    return "Розовый";
  }}

  function analyzeImagePixels(dataUrl) {{
    return new Promise((resolve) => {{
      if (!dataUrl) {{
        resolve(null);
        return;
      }}
      const img = new Image();
      img.onerror = () => resolve(null);
      img.onload = () => {{
        const size = 224;
        const canvas = document.createElement("canvas");
        canvas.width = size;
        canvas.height = size;
        const ctx = canvas.getContext("2d");
        ctx.drawImage(img, 0, 0, size, size);
        const data = ctx.getImageData(0, 0, size, size).data;

        const colorCounts = {{}};
        let count = 0, satSum = 0, valSum = 0, edgeCount = 0;
        let minX = size, maxX = 0, minY = size, maxY = 0, fgCount = 0;
        const bgR = data[0], bgG = data[1], bgB = data[2];

        for (let y = 0; y < size; y++) {{
          for (let x = 0; x < size; x++) {{
            const i = (y * size + x) * 4;
            const r = data[i], g = data[i + 1], b = data[i + 2];
            const diff = Math.abs(r - bgR) + Math.abs(g - bgG) + Math.abs(b - bgB);
            if (diff > 55) {{
              fgCount++;
              if (x < minX) minX = x;
              if (x > maxX) maxX = x;
              if (y < minY) minY = y;
              if (y > maxY) maxY = y;
            }}
            if (x >= 36 && x < 188 && y >= 36 && y < 188) {{
              count++;
              const [h, s, v] = rgbToHsv(r, g, b);
              satSum += s;
              valSum += v;
              const cname = classifyPixelColor(r, g, b);
              // Даем чуть больший вес насыщенным цветам, чем нейтральному фону
              const weight = s > 0.22 ? 1.8 : 1.0;
              colorCounts[cname] = (colorCounts[cname] || 0) + weight;
              if (x > 36) {{
                const prev = i - 4;
                const gDiff = Math.abs(r - data[prev]) + Math.abs(g - data[prev + 1]) + Math.abs(b - data[prev + 2]);
                if (gDiff > 65) edgeCount++;
              }}
            }}
          }}
        }}

        let colorName = "Серый";
        let bestWeight = -1;
        for (const [k, wVal] of Object.entries(colorCounts)) {{
          if (wVal > bestWeight) {{
            bestWeight = wVal;
            colorName = k;
          }}
        }}

        const w = Math.max(1, maxX - minX);
        const h = Math.max(1, maxY - minY);
        const aspect = fgCount > 20 ? w / h : 1.0;
        const fillRatio = fgCount / (size * size);
        const edgeDensity = edgeCount / Math.max(1, count);
        const satMean = satSum / Math.max(1, count);
        const valMean = valSum / Math.max(1, count);

        resolve({{
          colorName,
          featuresVec: [aspect, fillRatio, edgeDensity, satMean, valMean, 0.45],
          aspect
        }});
      }};
      img.src = dataUrl;
    }});
  }}

  function preprocessForOCR(imageDataUrl, invert) {{
    return new Promise((resolve) => {{
      const img = new Image();
      img.onerror = () => resolve(imageDataUrl);
      img.onload = () => {{
        const scale = img.width < 900 ? 900 / img.width : 1;
        const w = Math.round(img.width * scale);
        const h = Math.round(img.height * scale);
        const canvas = document.createElement("canvas");
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext("2d");
        ctx.drawImage(img, 0, 0, w, h);
        const imgData = ctx.getImageData(0, 0, w, h);
        const d = imgData.data;
        for (let i = 0; i < d.length; i += 4) {{
          let gray = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
          // Повышение контраста
          gray = (gray - 128) * 1.65 + 128;
          gray = Math.max(0, Math.min(255, gray));
          if (invert) gray = 255 - gray;
          d[i] = d[i + 1] = d[i + 2] = gray;
        }}
        ctx.putImageData(imgData, 0, 0);
        resolve(canvas.toDataURL("image/png"));
      }};
      img.src = imageDataUrl;
    }});
  }}

  function scoreOcrReadability(s) {{
    const cyr = (s.match(/[а-яА-ЯёЁ]/g) || []).length;
    const digs = (s.match(/[0-9]/g) || []).length;
    return cyr * 2 + digs;
  }}

  async function recognizeText(imageDataUrl) {{
    if (!imageDataUrl || !window.Tesseract || typeof window.Tesseract.recognize !== "function") {{
      return "";
    }}
    try {{
      const [imgNormal, imgInverted] = await Promise.all([
        preprocessForOCR(imageDataUrl, false),
        preprocessForOCR(imageDataUrl, true)
      ]);
      const runPass = async (src) => {{
        const timeoutPromise = new Promise((resolve) => setTimeout(() => resolve(null), 10000));
        const ocrPromise = window.Tesseract.recognize(src, "rus+eng");
        const res = await Promise.race([ocrPromise, timeoutPromise]);
        const raw = res && res.data && res.data.text ? res.data.text : "";
        return raw.replace(/\\s+/g, " ").trim();
      }};
      const [t1, t2] = await Promise.all([runPass(imgNormal), runPass(imgInverted)]);
      return scoreOcrReadability(t2) > scoreOcrReadability(t1) ? t2 : t1;
    }} catch (e) {{
      return "";
    }}
  }}

  async function analyze({{ imageDataUrl, text, fileName, items, threshold }}) {{
    const model = window.SCHOOL_AI_MODEL;
    const ocrText = await recognizeText(imageDataUrl);
    const q = `${{text || ""}} ${{fileName || ""}} ${{ocrText}}`.toLowerCase();
    const isFoundIntent = /(наш[её]л|нашла|находк|подобрал|оставлен|лежит)/.test(q) || !/(потерял|потеряла|ищу|пропал)/.test(q);

    const visual = await analyzeImagePixels(imageDataUrl);
    const detectedColor = visual ? visual.colorName : "Не определен";

    // Классификация по обученным центроидам + ключевым словам
    let bestClass = model.classes[0];
    let bestScore = -1;
    let resolvedName = bestClass.label_ru;

    model.classes.forEach((cls, idx) => {{
      let score = 0;

      if (visual) {{
        const c = model.centroids[idx];
        let dist2 = 0;
        for (let k = 0; k < 5; k++) {{
          const norm = (visual.featuresVec[k] - model.mean[k]) / model.std[k];
          dist2 += (norm - c[k]) * (norm - c[k]);
        }}
        score += Math.max(0, 75 - Math.sqrt(dist2) * 14);
      }} else {{
        score += 40;
      }}

      // Проверка подтипов и ключевых слов (например: учебник по истории)
      let matchedSubtype = null;
      for (const sub of cls.subtypes || []) {{
        for (const kw of sub.keywords || []) {{
          if (q.includes(kw)) {{
            score += 45;
            matchedSubtype = sub.name;
            break;
          }}
        }}
        if (matchedSubtype) break;
      }}

      if (score > bestScore) {{
        bestScore = score;
        bestClass = cls;
        resolvedName = matchedSubtype || cls.label_ru;
      }}
    }});

    const confidence = Math.min(97, Math.max(62, Math.round(bestScore)));
    const features = [
      ...bestClass.default_features,
      visual ? `определенный цвет: ${{detectedColor.toLowerCase()}}` : "анализ по текстовому описанию"
    ];
    if (visual && visual.aspect > 1.25) {{
      features.push("горизонтальная ориентация объекта");
    }} else if (visual && visual.aspect < 0.85) {{
      features.push("вертикальная ориентация объекта");
    }}

    // Поиск людей, которые ИЩУТ похожую вещь (status === "lost")
    const gradeMatch = q.match(/\\b(5|6|7|8|9|10|11)\\s*класс/);
    if (gradeMatch && bestClass.id === "textbook" && !resolvedName.includes("класс")) {{
      resolvedName = `${{resolvedName}} (${{gradeMatch[1]}} класс)`;
    }}

    const nameTokens = resolvedName.toLowerCase().split(/\\s+/).filter((w) => w.length > 2);
    const ocrTokens = ocrText.toLowerCase().split(/[^a-zа-яё0-9]+/i).filter((w) => w.length > 3);
    const colorToken = detectedColor.toLowerCase().slice(0, 4);

    const scoreItem = (it) => {{
      const hay = `${{it.item_name}} ${{it.category}} ${{it.description}} ${{it.location}}`.toLowerCase();
      let s = 35;
      if (it.category === bestClass.category) s += 28;
      if (it.iconType === bestClass.iconType) s += 20;
      if (colorToken && hay.includes(colorToken)) s += 10;
      nameTokens.forEach((t) => {{
        if (hay.includes(t)) s += 12;
      }});
      ocrTokens.slice(0, 8).forEach((t) => {{
        if (hay.includes(t)) s += 10;
      }});
      return Math.min(98, s);
    }};

    const lostMatches = items
      .filter((it) => it.status === "lost")
      .map((it) => ({{ item: it, score: scoreItem(it) }}))
      .filter((x) => x.score >= threshold)
      .sort((a, b) => b.score - a.score);

    const allMatches = items
      .filter((it) => it.status !== "returned")
      .map((it) => ({{ item: it, score: scoreItem(it) }}))
      .filter((x) => x.score >= threshold)
      .sort((a, b) => b.score - a.score)
      .slice(0, 3);

    // Нечеткое распознавание предметов по фрагментам OCR
    if (bestClass.id === "textbook" && resolvedName === bestClass.label_ru) {{
      if (/(ист[оа]р|росс|1914|1945|ссср|век)/.test(q)) {{
        resolvedName = "Учебник по истории";
      }} else if (/(алгебр|геометр|матем)/.test(q)) {{
        resolvedName = "Учебник по алгебре";
      }} else if (/(англ|english|spot|star)/.test(q)) {{
        resolvedName = "Учебник по английскому языку";
      }} else if (/(физик|хим|биолог|географ)/.test(q)) {{
        resolvedName = "Учебник по естествознанию";
      }}
    }}
    if (gradeMatch && bestClass.id === "textbook" && !resolvedName.includes("класс")) {{
      resolvedName = `${{resolvedName}} (${{gradeMatch[1]}} класс)`;
    }}
    const fullTitle = resolvedName;

    return {{
      category: bestClass.category,
      itemName: fullTitle,
      baseName: resolvedName,
      colorName: detectedColor,
      ocrText,
      iconType: bestClass.iconType,
      features,
      confidence,
      isFoundIntent,
      lostMatches,
      allMatches
    }};
  }}

  return {{ analyze }};
}})();
"""
    with open(OUTPUT_JS, "w", encoding="utf-8") as f:
        f.write(js_code)
    print(f"Модель успешно экспортирована в {OUTPUT_JS}")


if __name__ == "__main__":
    train()
