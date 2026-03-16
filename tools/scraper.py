"""
iPASS AI 應用規劃師 — 考題爬蟲程式
====================================
說明：
  本程式示範如何從線上題庫頁面抓取考題、選項、答案與解析，
  並將資料整理成 JSON 格式，同時支援直接寫入 MySQL 資料庫。

使用技術：
  - requests + BeautifulSoup：適用於靜態頁面
  - Selenium：適用於動態（JavaScript 渲染）頁面（已附備用範例）

安裝依賴：
  pip install requests beautifulsoup4 lxml mysql-connector-python selenium

作者：Benlow / 協飛資訊科技
"""

import requests
from bs4 import BeautifulSoup
import json
import time
import random
import logging
import mysql.connector
from datetime import datetime
from dataclasses import dataclass, asdict
from typing import Optional

# ──────────────────────────────────────────────
# 日誌設定
# ──────────────────────────────────────────────
logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    handlers=[
        logging.FileHandler("scraper.log", encoding="utf-8"),
        logging.StreamHandler()
    ]
)
logger = logging.getLogger(__name__)


# ──────────────────────────────────────────────
# 資料結構定義
# ──────────────────────────────────────────────
@dataclass
class Question:
    """單一考題的資料結構"""
    question_text: str          # 題幹
    option_a: str               # 選項 A
    option_b: str               # 選項 B
    option_c: str               # 選項 C
    option_d: str               # 選項 D
    correct_answer: str         # 正確答案（A/B/C/D）
    explanation: str            # 詳細解說
    category: str = "AI應用"    # 題目分類
    difficulty: int = 1         # 難度（1=初級）
    source_url: str = ""        # 來源網址


# ──────────────────────────────────────────────
# 爬蟲核心類別
# ──────────────────────────────────────────────
class IPASSQuizScraper:
    """
    iPASS 考題爬蟲
    請依照實際目標網站的 HTML 結構調整 parse_question() 內的選擇器
    """

    # 目標網址列表（請替換為實際題庫網址）
    TARGET_URLS = [
        "https://example-quiz-site.com/ipass/ai/page/1",
        "https://example-quiz-site.com/ipass/ai/page/2",
        # 可繼續新增分頁網址 ...
    ]

    # 請求標頭（模擬瀏覽器，避免被封鎖）
    HEADERS = {
        "User-Agent": (
            "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
            "AppleWebKit/537.36 (KHTML, like Gecko) "
            "Chrome/124.0.0.0 Safari/537.36"
        ),
        "Accept-Language": "zh-TW,zh;q=0.9,en-US;q=0.8,en;q=0.7",
        "Accept": "text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8",
    }

    def __init__(self, db_config: Optional[dict] = None):
        """
        初始化爬蟲
        :param db_config: MySQL 連線設定（若為 None 則只輸出 JSON）
        """
        self.session = requests.Session()
        self.session.headers.update(self.HEADERS)
        self.db_config = db_config
        self.questions: list[Question] = []

    # ────────────────────────────────
    # 1. 抓取單一頁面的 HTML
    # ────────────────────────────────
    def fetch_page(self, url: str, retries: int = 3) -> Optional[str]:
        """
        發送 HTTP GET，取得頁面 HTML
        :param url:     目標網址
        :param retries: 失敗重試次數
        """
        for attempt in range(1, retries + 1):
            try:
                response = self.session.get(url, timeout=15)
                response.raise_for_status()         # 非 2xx 狀態碼會拋出例外
                response.encoding = "utf-8"
                logger.info(f"[成功] 抓取頁面：{url}")
                return response.text
            except requests.exceptions.HTTPError as e:
                logger.warning(f"[HTTP錯誤] {e} — 第 {attempt} 次嘗試")
            except requests.exceptions.ConnectionError:
                logger.warning(f"[連線失敗] {url} — 第 {attempt} 次嘗試")
            except requests.exceptions.Timeout:
                logger.warning(f"[逾時] {url} — 第 {attempt} 次嘗試")

            if attempt < retries:
                # 隨機延遲 2~5 秒後重試，降低對伺服器的衝擊
                delay = random.uniform(2, 5)
                logger.info(f"等待 {delay:.1f} 秒後重試...")
                time.sleep(delay)

        logger.error(f"[放棄] 無法抓取：{url}")
        return None

    # ────────────────────────────────
    # 2. 解析 HTML，擷取考題資料
    # ────────────────────────────────
    def parse_questions(self, html: str, source_url: str) -> list[Question]:
        """
        解析頁面 HTML，回傳考題清單。
        ⚠️  請依照實際網站結構調整以下 CSS 選擇器！
        """
        soup = BeautifulSoup(html, "lxml")
        questions = []

        # 假設每題被包在 <div class="question-block"> 內
        question_blocks = soup.select("div.question-block")

        if not question_blocks:
            logger.warning(f"[警告] 在 {source_url} 找不到題目區塊，請確認 CSS 選擇器")
            return questions

        for block in question_blocks:
            try:
                # ── 題幹 ──
                q_text_el = block.select_one("p.question-text, .q-stem")
                question_text = q_text_el.get_text(strip=True) if q_text_el else ""

                # ── 四個選項 ──
                options = block.select("li.option, .choice-item")
                option_texts = [opt.get_text(strip=True) for opt in options]

                # 補足不足 4 個選項的情況
                while len(option_texts) < 4:
                    option_texts.append("")

                # ── 正確答案（通常是 data 屬性或隱藏欄位）──
                answer_el = block.select_one("[data-answer], .correct-answer, input[name='answer']")
                correct_answer = ""
                if answer_el:
                    correct_answer = (
                        answer_el.get("data-answer")
                        or answer_el.get("value")
                        or answer_el.get_text(strip=True)
                    ).upper().strip()

                # ── 解說 ──
                exp_el = block.select_one(".explanation, .answer-detail, .解析")
                explanation = exp_el.get_text(strip=True) if exp_el else "（暫無解析）"

                # 驗證必要欄位
                if not question_text or not correct_answer:
                    logger.debug(f"[略過] 題目不完整：{question_text[:30]}...")
                    continue

                q = Question(
                    question_text=question_text,
                    option_a=option_texts[0],
                    option_b=option_texts[1],
                    option_c=option_texts[2],
                    option_d=option_texts[3],
                    correct_answer=correct_answer,
                    explanation=explanation,
                    source_url=source_url,
                )
                questions.append(q)

            except Exception as e:
                logger.error(f"[解析錯誤] {e}")
                continue

        logger.info(f"[解析完成] 本頁共解析 {len(questions)} 題")
        return questions

    # ────────────────────────────────
    # 3. 主流程：抓取所有頁面
    # ────────────────────────────────
    def run(self) -> list[Question]:
        """執行完整爬取流程"""
        logger.info("=== 開始爬取 iPASS 考題 ===")

        for url in self.TARGET_URLS:
            html = self.fetch_page(url)
            if html:
                questions = self.parse_questions(html, url)
                self.questions.extend(questions)

            # 每頁之間隨機等待 3~7 秒（禮貌性延遲）
            delay = random.uniform(3, 7)
            logger.info(f"等待 {delay:.1f} 秒後繼續下一頁...")
            time.sleep(delay)

        logger.info(f"=== 爬取完成！共收集 {len(self.questions)} 題 ===")
        return self.questions

    # ────────────────────────────────
    # 4. 輸出為 JSON 檔案
    # ────────────────────────────────
    def save_to_json(self, filename: str = "questions.json"):
        """將爬取的考題儲存為 JSON"""
        data = {
            "scraped_at": datetime.now().isoformat(),
            "total": len(self.questions),
            "questions": [asdict(q) for q in self.questions]
        }
        with open(filename, "w", encoding="utf-8") as f:
            json.dump(data, f, ensure_ascii=False, indent=2)
        logger.info(f"[儲存] JSON 已寫入：{filename}")

    # ────────────────────────────────
    # 5. 寫入 MySQL 資料庫
    # ────────────────────────────────
    def save_to_mysql(self):
        """將考題批次寫入 MySQL 資料庫"""
        if not self.db_config:
            logger.warning("[略過] 未設定資料庫連線")
            return

        try:
            conn = mysql.connector.connect(**self.db_config)
            cursor = conn.cursor()

            sql = """
                INSERT INTO questions
                    (question_text, option_a, option_b, option_c, option_d,
                     correct_answer, explanation, category, difficulty, source_url)
                VALUES
                    (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
                ON DUPLICATE KEY UPDATE
                    explanation = VALUES(explanation)
            """

            batch = [
                (
                    q.question_text, q.option_a, q.option_b,
                    q.option_c, q.option_d, q.correct_answer,
                    q.explanation, q.category, q.difficulty, q.source_url
                )
                for q in self.questions
            ]

            cursor.executemany(sql, batch)
            conn.commit()
            logger.info(f"[資料庫] 成功寫入 {cursor.rowcount} 筆考題")

        except mysql.connector.Error as e:
            logger.error(f"[資料庫錯誤] {e}")
        finally:
            if conn.is_connected():
                cursor.close()
                conn.close()


# ──────────────────────────────────────────────
# ★ 備用方案：Selenium 動態頁面爬蟲（JavaScript 渲染）
# ──────────────────────────────────────────────
def scrape_with_selenium(url: str) -> str:
    """
    使用 Selenium 處理需要 JavaScript 渲染的動態頁面
    需要安裝：pip install selenium
    並下載對應版本的 ChromeDriver 或使用 webdriver-manager
    """
    from selenium import webdriver
    from selenium.webdriver.chrome.options import Options
    from selenium.webdriver.common.by import By
    from selenium.webdriver.support.ui import WebDriverWait
    from selenium.webdriver.support import expected_conditions as EC

    options = Options()
    options.add_argument("--headless")          # 無頭模式（不開瀏覽器視窗）
    options.add_argument("--no-sandbox")
    options.add_argument("--disable-dev-shm-usage")
    options.add_argument("--lang=zh-TW")

    driver = webdriver.Chrome(options=options)

    try:
        driver.get(url)
        # 等待題目區塊出現（最多等 10 秒）
        WebDriverWait(driver, 10).until(
            EC.presence_of_element_located((By.CSS_SELECTOR, "div.question-block"))
        )
        time.sleep(1)  # 額外等待動態內容載入
        return driver.page_source
    finally:
        driver.quit()


# ──────────────────────────────────────────────
# 程式進入點
# ──────────────────────────────────────────────
if __name__ == "__main__":
    # MySQL 連線設定（視需求填入）
    DB_CONFIG = {
        "host": "localhost",
        "port": 3306,
        "user": "root",
        "password": "your_password",
        "database": "ipass_quiz",
        "charset": "utf8mb4",
    }

    scraper = IPASSQuizScraper(db_config=DB_CONFIG)
    scraper.run()
    scraper.save_to_json("questions.json")   # 同時輸出 JSON 備份
    scraper.save_to_mysql()                  # 寫入資料庫
