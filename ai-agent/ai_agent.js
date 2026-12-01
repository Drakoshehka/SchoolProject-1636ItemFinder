// Автоматически сгенерировано скриптом ai-agent/train_agent.py
// Точность на локальном датасете: 95.7% (140 изображений)

window.SCHOOL_AI_MODEL = {
  "accuracy": 95.7,
  "trainedSamples": 140,
  "mean": [
    1.191616,
    0.210646,
    0.017256,
    0.252791,
    0.74511,
    0.540648
  ],
  "std": [
    0.84358,
    0.096067,
    0.00849,
    0.125488,
    0.152375,
    0.107136
  ],
  "centroids": [
    [
      -0.537378,
      1.58996,
      1.28914,
      1.539667,
      0.260977,
      0.336183
    ],
    [
      1.805732,
      -0.290833,
      -0.385069,
      0.296706,
      0.291214,
      0.075149
    ],
    [
      -0.582774,
      1.00331,
      1.695251,
      -0.634518,
      -1.251226,
      0.643509
    ],
    [
      -0.968903,
      -0.390309,
      -0.749395,
      -0.111488,
      0.47945,
      0.15602
    ],
    [
      -0.842367,
      0.31899,
      -0.05126,
      0.386219,
      -1.225372,
      0.963716
    ],
    [
      1.13139,
      -0.728631,
      -1.01231,
      -0.234872,
      0.662215,
      -0.303033
    ],
    [
      -0.005694,
      -1.502491,
      -0.786367,
      -1.241714,
      0.782741,
      -1.871549
    ]
  ],
  "classes": [
    {
      "id": "textbook",
      "label_ru": "Учебник",
      "category": "Учебники и другое",
      "iconType": "book",
      "default_features": [
        "прямоугольная форма обложки",
        "твердый или мягкий переплет",
        "печатные элементы и графика на обложке"
      ],
      "subtypes": [
        {
          "name": "Учебник по истории",
          "keywords": [
            "истори",
            "history",
            "росси",
            "всеобщ",
            "1914",
            "1945",
            "век",
            "мединск",
            "торкунов"
          ]
        },
        {
          "name": "Учебник по алгебре",
          "keywords": [
            "алгебр",
            "матем",
            "геометр",
            "algebra",
            "мордкович",
            "мерзляк"
          ]
        },
        {
          "name": "Учебник по физике",
          "keywords": [
            "физик",
            "химия",
            "биолог",
            "географ",
            "перышкин"
          ]
        },
        {
          "name": "Учебник по английскому языку",
          "keywords": [
            "английск",
            "english",
            "spotlight",
            "starlight"
          ]
        },
        {
          "name": "Учебник по русскому языку",
          "keywords": [
            "русск",
            "литератур",
            "обществозн"
          ]
        }
      ]
    },
    {
      "id": "pencil_case",
      "label_ru": "Пенал",
      "category": "Канцелярия",
      "iconType": "pencil_case",
      "default_features": [
        "вытянутая горизонтальная форма",
        "тканевый или пластиковый корпус",
        "молния или застежка"
      ],
      "subtypes": [
        {
          "name": "Пенал школьный",
          "keywords": [
            "пенал",
            "pencil",
            "ручк",
            "карандаш",
            "машинк"
          ]
        }
      ]
    },
    {
      "id": "calculator",
      "label_ru": "Калькулятор",
      "category": "Канцелярия",
      "iconType": "calculator",
      "default_features": [
        "компактный прямоугольный корпус",
        "верхний ЖК-дисплей",
        "сетка цифровых кнопок"
      ],
      "subtypes": [
        {
          "name": "Инженерный калькулятор",
          "keywords": [
            "инженер",
            "casio",
            "научн",
            "fx-"
          ]
        },
        {
          "name": "Калькулятор",
          "keywords": [
            "калькулятор",
            "calc",
            "citizen"
          ]
        }
      ]
    },
    {
      "id": "water_bottle",
      "label_ru": "Бутылка для воды",
      "category": "Учебники и другое",
      "iconType": "bottle",
      "default_features": [
        "вытянутый цилиндрический силуэт",
        "сужение у горлышка и крышки",
        "гладкая полупрозрачная или матовая поверхность"
      ],
      "subtypes": [
        {
          "name": "Спортивная бутылка для воды",
          "keywords": [
            "бутыл",
            "вод",
            "термос",
            "bottle",
            "фляг",
            "aqua",
            "sport"
          ]
        }
      ]
    },
    {
      "id": "phone",
      "label_ru": "Смартфон",
      "category": "Гаджеты и ключи",
      "iconType": "phone",
      "default_features": [
        "тонкий вертикальный прямоугольник",
        "гладкий темный экран или чехол",
        "скругленные углы корпуса"
      ],
      "subtypes": [
        {
          "name": "Смартфон iPhone",
          "keywords": [
            "iphone",
            "айфон",
            "apple"
          ]
        },
        {
          "name": "Смартфон",
          "keywords": [
            "телефон",
            "смартфон",
            "samsung",
            "xiaomi",
            "redmi",
            "phone"
          ]
        }
      ]
    },
    {
      "id": "shoes",
      "label_ru": "Сменная обувь (кроссовки)",
      "category": "Сменка и одежда",
      "iconType": "shoes",
      "default_features": [
        "характерный профиль подошвы и верха",
        "текстильная или кожаная фактура",
        "шнурки или липучки"
      ],
      "subtypes": [
        {
          "name": "Сменная обувь (кроссовки)",
          "keywords": [
            "кроссов",
            "сменк",
            "обув",
            "кед",
            "shoes",
            "nike",
            "adidas",
            "puma"
          ]
        }
      ]
    },
    {
      "id": "keys",
      "label_ru": "Связка ключей",
      "category": "Гаджеты и ключи",
      "iconType": "keys",
      "default_features": [
        "металлический блеск и мелкие детали",
        "кольцо с брелоком или домофонным чипом"
      ],
      "subtypes": [
        {
          "name": "Связка ключей с брелоком",
          "keywords": [
            "ключ",
            "брелок",
            "домофон",
            "key"
          ]
        }
      ]
    }
  ]
};

window.SCHOOL_AI_AGENT = (function () {
  const COLOR_REFS = [
    { name: "Черный", rgb: [30, 32, 38] },
    { name: "Белый", rgb: [242, 244, 248] },
    { name: "Серый", rgb: [135, 140, 150] },
    { name: "Синий", rgb: [45, 95, 210] },
    { name: "Голубой", rgb: [75, 175, 235] },
    { name: "Красный", rgb: [205, 50, 60] },
    { name: "Зеленый", rgb: [45, 165, 95] },
    { name: "Желтый", rgb: [235, 195, 50] },
    { name: "Оранжевый", rgb: [235, 125, 45] },
    { name: "Фиолетовый", rgb: [130, 80, 200] },
    { name: "Коричневый", rgb: [135, 90, 55] }
  ];

  function rgbToHsv(r, g, b) {
    r /= 255; g /= 255; b /= 255;
    const max = Math.max(r, g, b), min = Math.min(r, g, b);
    const d = max - min;
    let h = 0;
    if (d !== 0) {
      if (max === r) h = ((g - b) / d + (g < b ? 6 : 0)) * 60;
      else if (max === g) h = ((b - r) / d + 2) * 60;
      else h = ((r - g) / d + 4) * 60;
    }
    const s = max === 0 ? 0 : d / max;
    return [h, s, max];
  }

  function classifyPixelColor(r, g, b) {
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
  }

  function analyzeImagePixels(dataUrl) {
    return new Promise((resolve) => {
      if (!dataUrl) {
        resolve(null);
        return;
      }
      const img = new Image();
      img.onerror = () => resolve(null);
      img.onload = () => {
        const size = 224;
        const canvas = document.createElement("canvas");
        canvas.width = size;
        canvas.height = size;
        const ctx = canvas.getContext("2d");
        ctx.drawImage(img, 0, 0, size, size);
        const data = ctx.getImageData(0, 0, size, size).data;

        const colorCounts = {};
        let count = 0, satSum = 0, valSum = 0, edgeCount = 0;
        let minX = size, maxX = 0, minY = size, maxY = 0, fgCount = 0;
        const bgR = data[0], bgG = data[1], bgB = data[2];

        for (let y = 0; y < size; y++) {
          for (let x = 0; x < size; x++) {
            const i = (y * size + x) * 4;
            const r = data[i], g = data[i + 1], b = data[i + 2];
            const diff = Math.abs(r - bgR) + Math.abs(g - bgG) + Math.abs(b - bgB);
            if (diff > 55) {
              fgCount++;
              if (x < minX) minX = x;
              if (x > maxX) maxX = x;
              if (y < minY) minY = y;
              if (y > maxY) maxY = y;
            }
            if (x >= 36 && x < 188 && y >= 36 && y < 188) {
              count++;
              const [h, s, v] = rgbToHsv(r, g, b);
              satSum += s;
              valSum += v;
              const cname = classifyPixelColor(r, g, b);
              // Даем чуть больший вес насыщенным цветам, чем нейтральному фону
              const weight = s > 0.22 ? 1.8 : 1.0;
              colorCounts[cname] = (colorCounts[cname] || 0) + weight;
              if (x > 36) {
                const prev = i - 4;
                const gDiff = Math.abs(r - data[prev]) + Math.abs(g - data[prev + 1]) + Math.abs(b - data[prev + 2]);
                if (gDiff > 65) edgeCount++;
              }
            }
          }
        }

        let colorName = "Серый";
        let bestWeight = -1;
        for (const [k, wVal] of Object.entries(colorCounts)) {
          if (wVal > bestWeight) {
            bestWeight = wVal;
            colorName = k;
          }
        }

        const w = Math.max(1, maxX - minX);
        const h = Math.max(1, maxY - minY);
        const aspect = fgCount > 20 ? w / h : 1.0;
        const fillRatio = fgCount / (size * size);
        const edgeDensity = edgeCount / Math.max(1, count);
        const satMean = satSum / Math.max(1, count);
        const valMean = valSum / Math.max(1, count);

        resolve({
          colorName,
          featuresVec: [aspect, fillRatio, edgeDensity, satMean, valMean, 0.45],
          aspect
        });
      };
      img.src = dataUrl;
    });
  }

  function preprocessForOCR(imageDataUrl, invert) {
    return new Promise((resolve) => {
      const img = new Image();
      img.onerror = () => resolve(imageDataUrl);
      img.onload = () => {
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
        for (let i = 0; i < d.length; i += 4) {
          let gray = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
          // Повышение контраста
          gray = (gray - 128) * 1.65 + 128;
          gray = Math.max(0, Math.min(255, gray));
          if (invert) gray = 255 - gray;
          d[i] = d[i + 1] = d[i + 2] = gray;
        }
        ctx.putImageData(imgData, 0, 0);
        resolve(canvas.toDataURL("image/png"));
      };
      img.src = imageDataUrl;
    });
  }

  function scoreOcrReadability(s) {
    const cyr = (s.match(/[а-яА-ЯёЁ]/g) || []).length;
    const digs = (s.match(/[0-9]/g) || []).length;
    return cyr * 2 + digs;
  }

  async function recognizeText(imageDataUrl) {
    if (!imageDataUrl || !window.Tesseract || typeof window.Tesseract.recognize !== "function") {
      return "";
    }
    try {
      const [imgNormal, imgInverted] = await Promise.all([
        preprocessForOCR(imageDataUrl, false),
        preprocessForOCR(imageDataUrl, true)
      ]);
      const runPass = async (src) => {
        const timeoutPromise = new Promise((resolve) => setTimeout(() => resolve(null), 10000));
        const ocrPromise = window.Tesseract.recognize(src, "rus+eng");
        const res = await Promise.race([ocrPromise, timeoutPromise]);
        const raw = res && res.data && res.data.text ? res.data.text : "";
        return raw.replace(/\s+/g, " ").trim();
      };
      const [t1, t2] = await Promise.all([runPass(imgNormal), runPass(imgInverted)]);
      return scoreOcrReadability(t2) > scoreOcrReadability(t1) ? t2 : t1;
    } catch (e) {
      return "";
    }
  }

  async function analyze({ imageDataUrl, text, fileName, items, threshold }) {
    const model = window.SCHOOL_AI_MODEL;
    const ocrText = await recognizeText(imageDataUrl);
    const q = `${text || ""} ${fileName || ""} ${ocrText}`.toLowerCase();
    const isFoundIntent = /(наш[её]л|нашла|находк|подобрал|оставлен|лежит)/.test(q) || !/(потерял|потеряла|ищу|пропал)/.test(q);

    const visual = await analyzeImagePixels(imageDataUrl);
    const detectedColor = visual ? visual.colorName : "Не определен";

    // Классификация по обученным центроидам + ключевым словам
    let bestClass = model.classes[0];
    let bestScore = -1;
    let resolvedName = bestClass.label_ru;

    model.classes.forEach((cls, idx) => {
      let score = 0;

      if (visual) {
        const c = model.centroids[idx];
        let dist2 = 0;
        for (let k = 0; k < 5; k++) {
          const norm = (visual.featuresVec[k] - model.mean[k]) / model.std[k];
          dist2 += (norm - c[k]) * (norm - c[k]);
        }
        score += Math.max(0, 75 - Math.sqrt(dist2) * 14);
      } else {
        score += 40;
      }

      // Проверка подтипов и ключевых слов (например: учебник по истории)
      let matchedSubtype = null;
      for (const sub of cls.subtypes || []) {
        for (const kw of sub.keywords || []) {
          if (q.includes(kw)) {
            score += 45;
            matchedSubtype = sub.name;
            break;
          }
        }
        if (matchedSubtype) break;
      }

      if (score > bestScore) {
        bestScore = score;
        bestClass = cls;
        resolvedName = matchedSubtype || cls.label_ru;
      }
    });

    const confidence = Math.min(97, Math.max(62, Math.round(bestScore)));
    const features = [
      ...bestClass.default_features,
      visual ? `определенный цвет: ${detectedColor.toLowerCase()}` : "анализ по текстовому описанию"
    ];
    if (visual && visual.aspect > 1.25) {
      features.push("горизонтальная ориентация объекта");
    } else if (visual && visual.aspect < 0.85) {
      features.push("вертикальная ориентация объекта");
    }

    // Поиск людей, которые ИЩУТ похожую вещь (status === "lost")
    const gradeMatch = q.match(/\b(5|6|7|8|9|10|11)\s*класс/);
    if (gradeMatch && bestClass.id === "textbook" && !resolvedName.includes("класс")) {
      resolvedName = `${resolvedName} (${gradeMatch[1]} класс)`;
    }

    const nameTokens = resolvedName.toLowerCase().split(/\s+/).filter((w) => w.length > 2);
    const ocrTokens = ocrText.toLowerCase().split(/[^a-zа-яё0-9]+/i).filter((w) => w.length > 3);
    const colorToken = detectedColor.toLowerCase().slice(0, 4);

    const scoreItem = (it) => {
      const hay = `${it.item_name} ${it.category} ${it.description} ${it.location}`.toLowerCase();
      let s = 35;
      if (it.category === bestClass.category) s += 28;
      if (it.iconType === bestClass.iconType) s += 20;
      if (colorToken && hay.includes(colorToken)) s += 10;
      nameTokens.forEach((t) => {
        if (hay.includes(t)) s += 12;
      });
      ocrTokens.slice(0, 8).forEach((t) => {
        if (hay.includes(t)) s += 10;
      });
      return Math.min(98, s);
    };

    const lostMatches = items
      .filter((it) => it.status === "lost")
      .map((it) => ({ item: it, score: scoreItem(it) }))
      .filter((x) => x.score >= threshold)
      .sort((a, b) => b.score - a.score);

    const allMatches = items
      .filter((it) => it.status !== "returned")
      .map((it) => ({ item: it, score: scoreItem(it) }))
      .filter((x) => x.score >= threshold)
      .sort((a, b) => b.score - a.score)
      .slice(0, 3);

    // Нечеткое распознавание предметов по фрагментам OCR
    if (bestClass.id === "textbook" && resolvedName === bestClass.label_ru) {
      if (/(ист[оа]р|росс|1914|1945|ссср|век)/.test(q)) {
        resolvedName = "Учебник по истории";
      } else if (/(алгебр|геометр|матем)/.test(q)) {
        resolvedName = "Учебник по алгебре";
      } else if (/(англ|english|spot|star)/.test(q)) {
        resolvedName = "Учебник по английскому языку";
      } else if (/(физик|хим|биолог|географ)/.test(q)) {
        resolvedName = "Учебник по естествознанию";
      }
    }
    if (gradeMatch && bestClass.id === "textbook" && !resolvedName.includes("класс")) {
      resolvedName = `${resolvedName} (${gradeMatch[1]} класс)`;
    }
    const fullTitle = resolvedName;

    return {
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
    };
  }

  return { analyze };
})();
