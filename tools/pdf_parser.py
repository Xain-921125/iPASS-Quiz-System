"""
iPASS AI 應用規劃師 — PDF 試題解析與資料庫匯入工具
====================================================
版本：2.0（針對官方 PDF 實際格式優化）

使用方式：
  1. 將 PDF 放在與此腳本相同的資料夾
  2. 修改下方 DB_CONFIG 密碼（XAMPP 預設空字串）
  3. 執行：python pdf_parser.py

支援格式（114年官方試題 PDF 實際格式）：
  題幹前半行
  答案字母 題號.          ← 或 題號. / 答案字母 分兩行
  題幹後半行（若有）
  (A)選項文字；
  (B)選項文字；
  (C)選項文字；
  (D)選項文字

安裝：pip install pdfplumber mysql-connector-python
"""

import re
import json
import logging
import pdfplumber
import mysql.connector
from pathlib import Path
from dataclasses import dataclass, asdict
from typing import Optional

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    handlers=[
        logging.FileHandler("pdf_parser.log", encoding="utf-8"),
        logging.StreamHandler()
    ]
)
logger = logging.getLogger(__name__)

# ── 資料庫設定（請依環境修改）──
DB_CONFIG = {
    "host":     "localhost",
    "port":     3306,
    "user":     "root",
    "password": "",       # XAMPP 預設為空字串
    "database": "ipass_quiz",
    "charset":  "utf8mb4",
}


def normalize_answer(ch: str) -> str:
    """將全形字母轉半形，取第一個 A-D 字母"""
    full2half = str.maketrans('ＡＢＣＤ', 'ABCD')
    ch = ch.strip().translate(full2half).upper()
    m = re.search(r'[ABCD]', ch)
    return m.group(0) if m else ''


def extract_pdf(path: str) -> str:
    """擷取 PDF 全文"""
    pages = []
    with pdfplumber.open(path) as pdf:
        for page in pdf.pages:
            t = page.extract_text(x_tolerance=3, y_tolerance=3)
            if t:
                pages.append(t)
    return '\n'.join(pages)


def parse_ipass_text(raw_text: str, category: str, source: str) -> list[dict]:
    """
    解析 iPASS 官方試題 PDF 文字。
    
    PDF 真實格式（由 pdfplumber 擷取）：
      - 題幹（可能跨行，分布在 header 的上下）
      - 「答案字母 題號.」或「題號.」+「答案字母」（分兩行）
      - (A)(B)(C)(D) 四個選項
    """
    # ── 1. 清理頁首頁尾 ──────────────────────────────────────
    lines = raw_text.splitlines()
    clean = []
    for line in lines:
        line = line.strip()
        if not line:
            continue
        if re.match(r'^114\s*年|^第\s*\d+\s*頁，|^考試日期|^答案\s*題\s*目|^《以下空白》', line):
            continue
        if re.match(r'^第[一二三四五六七八九十]+科[：:]', line):
            continue
        clean.append(line)

    # ── 2. 格式統一：合併「題號.」+「答案字母」 ──────────────
    # 例：「1.」(行) + 「B」(行) → 「B 1.」
    COMBINED_RE = re.compile(r'^([A-DＡ-Ｄ])\s+(\d+)[.．]\s*$')   # 「B 2.」
    NUM_ONLY_RE = re.compile(r'^(\d+)[.．]\s*$')                    # 「1.」
    ANS_ONLY_RE = re.compile(r'^([A-DＡ-Ｄ])\s*$')                  # 「B」

    normalized = []
    i = 0
    while i < len(clean):
        line = clean[i]
        num_m = NUM_ONLY_RE.match(line)
        if num_m and i+1 < len(clean) and ANS_ONLY_RE.match(clean[i+1]):
            # 合併為「答案 題號.」
            normalized.append(f"{clean[i+1].strip()} {num_m.group(1)}.")
            i += 2
        else:
            normalized.append(line)
            i += 1
    clean = normalized

    # ── 3. 找出所有「答案+題號」header 行的位置 ──────────────
    headers = []
    for i, line in enumerate(clean):
        m = COMBINED_RE.match(line)
        if m:
            headers.append((i, m.group(1), m.group(2)))

    OPTION_RE = re.compile(r'^\(([ABCD])\)\s*(.+)', re.IGNORECASE)

    # ── 4. 逐題解析 ────────────────────────────────────────
    questions = []
    for idx, (pos, raw_ans, q_num) in enumerate(headers):
        correct_answer = normalize_answer(raw_ans)
        next_pos = headers[idx+1][0] if idx+1 < len(headers) else len(clean)

        # 找此題最後一個選項行（精確截斷，避免帶入下一題題幹）
        last_option_line = pos
        for j in range(next_pos - 1, pos, -1):
            if OPTION_RE.match(clean[j]):
                last_option_line = j
                break

        # 向下：header 後到最後選項行
        q_lines_down = []
        options_raw  = []
        in_options   = False

        for j in range(pos + 1, last_option_line + 1):
            line = clean[j]
            opt_m = OPTION_RE.match(line)
            if opt_m:
                in_options = True
                options_raw.append([opt_m.group(1).upper(), opt_m.group(2).strip()])
            elif in_options and options_raw:
                options_raw[-1][1] += ' ' + line   # 跨行選項延續
            else:
                q_lines_down.append(line)           # 題幹延續

        # 向上：header 前到上一題最後選項後
        prev_end = headers[idx-1][0] if idx > 0 else -1
        q_lines_up = []
        for j in range(pos - 1, prev_end, -1):
            line = clean[j]
            if OPTION_RE.match(line):
                break
            q_lines_up.insert(0, line)

        question_text = re.sub(r'\s+', ' ', ' '.join(q_lines_up + q_lines_down)).strip()

        opts = {'A': '', 'B': '', 'C': '', 'D': ''}
        for key, text in options_raw:
            if key in opts:
                opts[key] = re.sub(r'\s+', ' ', text).strip().rstrip('；;')

        if not question_text or not all(opts.values()):
            logger.warning(f"題號 {q_num} 解析不完整，略過")
            continue

        questions.append({
            'question_no':    int(q_num),
            'question_text':  question_text,
            'option_a':       opts['A'],
            'option_b':       opts['B'],
            'option_c':       opts['C'],
            'option_d':       opts['D'],
            'correct_answer': correct_answer,
            'explanation':    f'本題正確答案為【{correct_answer}】。',
            'category':       category,
            'difficulty':     1,
            'source_url':     source,
        })

    return sorted(questions, key=lambda x: x['question_no'])


def save_to_mysql(questions: list[dict], db_config: dict) -> int:
    """批次寫入 MySQL，回傳新增筆數"""
    if not questions:
        return 0
    inserted = 0
    try:
        conn   = mysql.connector.connect(**db_config)
        cursor = conn.cursor()
        sql = """
            INSERT INTO questions
                (question_text, option_a, option_b, option_c, option_d,
                 correct_answer, explanation, category, difficulty, source_url)
            VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)
            ON DUPLICATE KEY UPDATE
                correct_answer = VALUES(correct_answer),
                explanation    = VALUES(explanation),
                updated_at     = CURRENT_TIMESTAMP
        """
        batch = [(
            q['question_text'], q['option_a'], q['option_b'],
            q['option_c'], q['option_d'], q['correct_answer'],
            q['explanation'], q['category'], q['difficulty'], q['source_url']
        ) for q in questions]
        cursor.executemany(sql, batch)
        conn.commit()
        inserted = cursor.rowcount
        logger.info(f"資料庫寫入成功：{inserted} 筆")
    except mysql.connector.Error as e:
        logger.error(f"資料庫錯誤：{e}")
    finally:
        if conn.is_connected():
            cursor.close()
            conn.close()
    return inserted


def batch_import(folder: str = ".", db_config: Optional[dict] = None):
    """掃描資料夾內所有 PDF 並批次解析匯入"""
    pdf_files = list(Path(folder).glob("*.pdf"))
    if not pdf_files:
        logger.warning(f"在 {folder} 找不到 PDF 檔案")
        return

    logger.info(f"找到 {len(pdf_files)} 個 PDF：")
    for f in pdf_files:
        logger.info(f"  - {f.name}")

    total = 0
    all_questions = []

    for pdf_file in pdf_files:
        name = pdf_file.name
        # 依檔名自動判斷分類
        if '第一科' in name or '基礎概論' in name:
            category = 'AI基礎概論'
        elif '第二科' in name or '生成式' in name:
            category = '生成式AI應用與規劃'
        else:
            category = 'AI應用規劃師初級'

        logger.info(f"\n處理：{name}（分類：{category}）")
        try:
            text = extract_pdf(str(pdf_file))
            questions = parse_ipass_text(text, category, name)
            logger.info(f"解析完成：{len(questions)} 題")
            all_questions.extend(questions)

            # JSON 備份
            json_path = pdf_file.with_suffix('.json')
            with open(json_path, 'w', encoding='utf-8') as f:
                json.dump(questions, f, ensure_ascii=False, indent=2)

            if db_config:
                total += save_to_mysql(questions, db_config)

        except Exception as e:
            logger.error(f"處理 {name} 失敗：{e}")

    logger.info(f"\n=== 完成！共匯入 {total} 題至資料庫 ===")
    return all_questions


if __name__ == "__main__":
    print("=" * 55)
    print("  iPASS AI 應用規劃師 PDF 解析匯入工具 v2.0")
    print("=" * 55)
    batch_import(folder=".", db_config=DB_CONFIG)
