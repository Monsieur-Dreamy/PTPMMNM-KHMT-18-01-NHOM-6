"""Playwright Scraper cho Google Maps (hỗ trợ link đầy đủ và link rút gọn maps.app.goo.gl)."""

from __future__ import annotations

import hashlib
import json
import re
from dataclasses import dataclass, field
from datetime import datetime, timedelta
from functools import lru_cache
from pathlib import Path
from typing import Any, Callable
from urllib.parse import parse_qs, urlencode, urlparse, urlunparse

import httpx

SELECTORS_PATH = Path(__file__).resolve().parent / "gmaps_selectors.json"

_COORD_EXACT_RE = re.compile(r"!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)")
_COORD_VIEWPORT_RE = re.compile(r"@(-?\d+\.\d+),(-?\d+\.\d+)")
_CID_HEX_RE = re.compile(r"!1s(0x[0-9a-fA-F]+:0x[0-9a-fA-F]+)")
_PLACE_PATH_NAME_RE = re.compile(r"/maps/place/([^/@?]+)")

_GOOGLE_TRANS_PREFIX_RE = re.compile(
    r"^\s*\((?:Được Google dịch|Translated by Google)\)\s*",
    flags=re.IGNORECASE | re.UNICODE,
)
_GOOGLE_ORIG_TAIL_RE = re.compile(
    r"\s*\((?:Bản gốc|Original)\).*$",
    flags=re.IGNORECASE | re.DOTALL | re.UNICODE,
)

_STAR_NUMBER_RE = re.compile(r"(\d(?:[.,]\d)?)")


@lru_cache(maxsize=1)
def load_selectors() -> dict[str, list[str]]:
    with SELECTORS_PATH.open("r", encoding="utf-8") as fh:
        return json.load(fh)


@dataclass
class ResolvedPlaceUrl:
    original_url: str
    resolved_url: str
    vi_url: str
    product_code: str
    latitude: float | None = None
    longitude: float | None = None
    fallback_name: str = ""


@dataclass
class ScrapedReview:
    author_name: str
    rating: int
    review_time: datetime
    content: str
    variant_label: str = "Khách Google Maps"
    is_star_only: bool = False


@dataclass
class ScrapedPlace:
    product_code: str
    name: str
    address: str
    source_url: str
    external_rating: float | None
    latitude: float | None
    longitude: float | None
    image_url: str | None
    reviews: list[ScrapedReview] = field(default_factory=list)


def _force_hl_vi(url: str) -> str:
    parsed = urlparse(url)
    qs = parse_qs(parsed.query, keep_blank_values=True)
    qs["hl"] = ["vi"]
    new_query = urlencode(qs, doseq=True)
    return urlunparse(parsed._replace(query=new_query))


def extract_coords_and_code(url: str) -> tuple[str, float | None, float | None, str]:
    """Tách mã place_id chuẩn chống trùng (product_code <= 64 ký tự) và tọa độ (lat, lng)."""
    lat: float | None = None
    lng: float | None = None

    m_exact = _COORD_EXACT_RE.search(url)
    if m_exact:
        lat, lng = float(m_exact.group(1)), float(m_exact.group(2))
    else:
        m_vp = _COORD_VIEWPORT_RE.search(url)
        if m_vp:
            lat, lng = float(m_vp.group(1)), float(m_vp.group(2))

    # Trích tên quán dự phòng từ URL /maps/place/<Name>/
    fallback_name = ""
    m_name = _PLACE_PATH_NAME_RE.search(url)
    if m_name:
        from urllib.parse import unquote_plus

        fallback_name = unquote_plus(m_name.group(1)).strip()

    # Tách định danh ổn định để làm product_code
    parsed = urlparse(url)
    qs = parse_qs(parsed.query)
    if "query_place_id" in qs and qs["query_place_id"]:
        raw_id = qs["query_place_id"][0].strip()
        product_code = f"GM_{raw_id[:58]}"
    elif "place_id" in qs and qs["place_id"]:
        raw_id = qs["place_id"][0].strip()
        product_code = f"GM_{raw_id[:58]}"
    else:
        m_cid = _CID_HEX_RE.search(url)
        if m_cid:
            cid_hash = hashlib.sha1(m_cid.group(1).lower().encode("utf-8")).hexdigest()[:16]
            product_code = f"GM_{cid_hash.upper()}"
        elif fallback_name and lat is not None and lng is not None:
            sig = f"{fallback_name.lower()}|{lat:.4f}|{lng:.4f}"
            product_code = f"GM_{hashlib.sha1(sig.encode('utf-8')).hexdigest()[:16].upper()}"
        else:
            canonical = urlunparse(parsed._replace(query="", fragment=""))
            product_code = f"GM_{hashlib.sha1(canonical.encode('utf-8')).hexdigest()[:16].upper()}"

    return product_code, lat, lng, fallback_name


def resolve_gmaps_url(raw_url: str) -> ResolvedPlaceUrl:
    """Giải mã link rút gọn (maps.app.goo.gl / goo.gl/maps) bằng httpx để lấy URL Google Maps đầy đủ."""
    cleaned = raw_url.strip()
    if not cleaned:
        raise ValueError("Đường dẫn Google Maps không được để trống.")
    if not (cleaned.startswith("http://") or cleaned.startswith("https://")):
        raise ValueError("Đường dẫn phải bắt đầu bằng http:// hoặc https://")

    resolved = cleaned
    lower = cleaned.lower()
    if "goo.gl" in lower or "g.co" in lower or "/maps/place/" not in lower:
        headers = {
            "User-Agent": (
                "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
                "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
            ),
            "Accept-Language": "vi-VN,vi;q=0.9,en;q=0.8",
        }
        try:
            with httpx.Client(follow_redirects=True, timeout=15.0, headers=headers) as client:
                resp = client.get(cleaned)
                resolved = str(resp.url)
        except Exception:
            resolved = cleaned

    product_code, lat, lng, fallback_name = extract_coords_and_code(resolved)
    vi_url = _force_hl_vi(resolved)
    return ResolvedPlaceUrl(
        original_url=cleaned,
        resolved_url=resolved,
        vi_url=vi_url,
        product_code=product_code,
        latitude=lat,
        longitude=lng,
        fallback_name=fallback_name,
    )


def clean_review_content(raw_text: str) -> str:
    """Loại bỏ tiền tố '(Được Google dịch)' và phần '(Bản gốc)...' khỏi nội dung nhận xét."""
    if not raw_text:
        return ""
    text = _GOOGLE_TRANS_PREFIX_RE.sub("", raw_text)
    text = _GOOGLE_ORIG_TAIL_RE.sub("", text)
    text = re.sub(r"[ \t]+", " ", text)
    text = re.sub(r"\n{3,}", "\n\n", text)
    return text.strip()


def parse_relative_time_vi(raw_time: str, now: datetime | None = None) -> datetime:
    """Quy đổi thời gian tương đối trên Google Maps ('2 tuần trước', 'một tháng trước'...) về DATETIME."""
    ref = now or datetime.now()
    if not raw_time:
        return ref
    s = raw_time.strip().lower()
    m_num = re.search(r"(\d+)", s)
    qty = int(m_num.group(1)) if m_num else 1

    if any(u in s for u in ("giây", "second")):
        return ref - timedelta(seconds=qty)
    if any(u in s for u in ("phút", "minute")):
        return ref - timedelta(minutes=qty)
    if any(u in s for u in ("giờ", "tiếng", "hour")):
        return ref - timedelta(hours=qty)
    if any(u in s for u in ("ngày", "day")):
        return ref - timedelta(days=qty)
    if any(u in s for u in ("tuần", "week")):
        return ref - timedelta(days=qty * 7)
    if any(u in s for u in ("tháng", "month")):
        return ref - timedelta(days=qty * 30)
    if any(u in s for u in ("năm", "year")):
        return ref - timedelta(days=qty * 365)
    return ref


def extract_variant_label(card_full_text: str) -> str:
    """Nhận diện hình thức trải nghiệm (Ăn tại chỗ / Mang đi / Giao hàng) trong thẻ đánh giá."""
    low = (card_full_text or "").lower()
    if "ăn tại chỗ" in low or "dine in" in low:
        return "Ăn tại chỗ"
    if "mang đi" in low or "takeout" in low or "take away" in low:
        return "Mang đi"
    if "giao hàng" in low or "delivery" in low:
        return "Giao hàng"
    return "Khách Google Maps"


def _first_text(page_or_loc: Any, selectors: list[str], timeout_ms: int = 1200) -> str:
    for sel in selectors:
        try:
            loc = page_or_loc.locator(sel).first
            if loc.count() > 0:
                txt = loc.inner_text(timeout=timeout_ms).strip()
                if txt:
                    return txt
        except Exception:
            continue
    return ""


def _first_attr(page_or_loc: Any, selectors: list[str], attr: str, timeout_ms: int = 1200) -> str:
    for sel in selectors:
        try:
            loc = page_or_loc.locator(sel).first
            if loc.count() > 0:
                val = loc.get_attribute(attr, timeout=timeout_ms)
                if val:
                    return val.strip()
        except Exception:
            continue
    return ""


def _click_first(page: Any, selectors: list[str], timeout_ms: int = 2500) -> bool:
    for sel in selectors:
        try:
            loc = page.locator(sel).first
            if loc.count() > 0 and loc.is_visible(timeout=timeout_ms):
                loc.click(timeout=timeout_ms)
                return True
        except Exception:
            continue
    return False


def is_playwright_available() -> bool:
    """Kiểm tra thư viện Playwright đã cài đặt sẵn sàng hay chưa."""
    try:
        import playwright.sync_api  # noqa: F401

        return True
    except ImportError:
        return False


def scrape_google_maps_place(
    resolved: ResolvedPlaceUrl,
    max_reviews: int = 30,
    progress_cb: Callable[[int, str], None] | None = None,
) -> ScrapedPlace:
    """Mở trang Google Maps bằng Playwright Chromium headless (?hl=vi) và cào tối đa max_reviews bài đánh giá."""
    from playwright.sync_api import sync_playwright

    selectors = load_selectors()
    safe_max = max(1, min(100, int(max_reviews)))

    def _report(pct: int, msg: str) -> None:
        if progress_cb:
            progress_cb(pct, msg)

    _report(12, "Đang khởi động trình duyệt Chromium (Playwright)...")

    with sync_playwright() as p:
        browser = None
        launch_args = [
            "--disable-blink-features=AutomationControlled",
            "--no-sandbox",
            "--disable-dev-shm-usage",
            "--lang=vi-VN",
        ]
        try:
            browser = p.chromium.launch(headless=True, args=launch_args)
        except Exception:
            # Dự phòng dùng Google Chrome cài sẵn trên Windows nếu Chromium chưa tải xong
            browser = p.chromium.launch(headless=True, channel="chrome", args=launch_args)

        try:
            context = browser.new_context(
                locale="vi-VN",
                viewport={"width": 1366, "height": 900},
                user_agent=(
                    "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
                    "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
                ),
            )
            page = context.new_page()

            _report(18, "Đang tải trang quán ăn trên Google Maps (tiếng Việt)...")
            last_goto_err: Exception | None = None
            for attempt in range(3):
                try:
                    page.goto(resolved.vi_url, wait_until="domcontentloaded", timeout=45000)
                    last_goto_err = None
                    break
                except Exception as goto_exc:
                    last_goto_err = goto_exc
                    if attempt < 2:
                        _report(18, f"Kết nối mạng/DNS tạm chập chờn — đang thử tải lại lần {attempt + 2}/3...")
                        page.wait_for_timeout(1800)
            if last_goto_err is not None:
                raise last_goto_err
            page.wait_for_timeout(2200)

            # Bỏ qua trang consent nếu Google hiển thị
            if "consent.google" in page.url.lower():
                _click_first(page, selectors["consent_accept_buttons"], timeout_ms=3000)
                page.wait_for_timeout(2500)

            # Đợi tiêu đề quán thực sự (h1.DUwDvf) xuất hiện — tránh bắt nhầm h1 "Kết quả" của sidebar tìm kiếm
            try:
                page.wait_for_selector("h1.DUwDvf", timeout=12000)
            except Exception:
                try:
                    page.wait_for_selector("h1", timeout=5000)
                except Exception:
                    pass
            page.wait_for_timeout(1200)

            final_url = page.url
            final_code, final_lat, final_lng, url_name = extract_coords_and_code(final_url)
            product_code = final_code if "/maps/place/" in final_url else resolved.product_code
            lat = final_lat if final_lat is not None else resolved.latitude
            lng = final_lng if final_lng is not None else resolved.longitude

            place_name = _first_text(page, selectors["place_title"], timeout_ms=2500)
            if place_name.strip().lower() in {"", "kết quả", "results", "google maps"}:
                place_name = url_name or resolved.fallback_name or f"Quán ăn {product_code}"

            address = _first_text(page, selectors["place_address"], timeout_ms=1500)
            if address.lower().startswith("địa chỉ:"):
                address = address[8:].strip()
            if not address:
                addr_aria = _first_attr(page, selectors["place_address"], "aria-label", timeout_ms=1000)
                address = re.sub(r"^(?:Địa chỉ|Address)\s*:\s*", "", addr_aria, flags=re.IGNORECASE).strip()

            rating_text = _first_text(page, selectors["place_rating"], timeout_ms=1500)
            if not rating_text:
                rating_text = _first_attr(page, selectors["place_rating"], "aria-label", timeout_ms=1000)
            external_rating: float | None = None
            m_rat = _STAR_NUMBER_RE.search(rating_text.replace(",", "."))
            if m_rat:
                val = float(m_rat.group(1))
                if 0.0 <= val <= 5.0:
                    external_rating = round(val, 2)

            image_url = _first_attr(page, selectors["place_photo"], "src", timeout_ms=1500) or None

            _report(28, f"Đã nhận diện quán \"{place_name}\" — đang mở tab Bài đánh giá...")

            # Mở tab Bài đánh giá
            clicked_tab = _click_first(page, selectors["reviews_tab"], timeout_ms=3500)
            if clicked_tab:
                page.wait_for_timeout(2000)

            # Sắp xếp theo Mới nhất
            if _click_first(page, selectors["sort_button"], timeout_ms=2500):
                page.wait_for_timeout(900)
                if _click_first(page, selectors["sort_newest_item"], timeout_ms=2500):
                    page.wait_for_timeout(1800)

            _report(35, f"Đang cuộn tải tối đa {safe_max} bài đánh giá mới nhất...")

            # Tìm vùng cuộn & tải danh sách thẻ bài đánh giá
            card_selector = selectors["review_card"][0]
            if page.locator(card_selector).count() == 0:
                card_selector = selectors["review_card"][-1]

            scroll_sel = None
            for cand in selectors["scrollable_feed"]:
                if page.locator(cand).count() > 0:
                    scroll_sel = cand
                    break

            prev_count = 0
            stagnant_rounds = 0
            for scroll_round in range(16):
                cur_count = page.locator(card_selector).count()
                if cur_count >= safe_max:
                    break
                if cur_count == prev_count:
                    stagnant_rounds += 1
                    if stagnant_rounds >= 3:
                        break
                else:
                    stagnant_rounds = 0
                    prev_count = cur_count

                pct = min(48, 35 + scroll_round)
                _report(pct, f"Đã tải {cur_count}/{safe_max} bài đánh giá...")

                if scroll_sel:
                    page.evaluate(
                        """(cardSel) => {
                            const card = document.querySelector(cardSel);
                            let el = card ? card.parentElement : null;
                            while (el && el !== document.body) {
                                const st = window.getComputedStyle(el);
                                if ((st.overflowY === 'auto' || st.overflowY === 'scroll') && el.scrollHeight > el.clientHeight + 20) {
                                    el.scrollTop = el.scrollHeight;
                                    return true;
                                }
                                el = el.parentElement;
                            }
                            const boxes = document.querySelectorAll('div.m6QErb.DxyBCb');
                            boxes.forEach(b => { if (b.scrollHeight > b.clientHeight) b.scrollTop = b.scrollHeight; });
                            return false;
                        }""",
                        card_selector,
                    )
                else:
                    page.mouse.wheel(0, 2400)
                page.wait_for_timeout(1200)

            # Bấm tất cả nút "Thêm" / "Xem thêm" để mở rộng nhận xét dài
            _report(50, "Đang mở rộng nội dung chi tiết các bài đánh giá...")
            try:
                page.evaluate(
                    """(cardSel) => {
                        document.querySelectorAll(cardSel + ' button.w8nwRe').forEach(btn => {
                            try { btn.click(); } catch (e) {}
                        });
                    }""",
                    card_selector,
                )
                page.wait_for_timeout(500)
            except Exception:
                pass
            for more_sel in selectors["expand_more_button"]:
                try:
                    btns = page.locator(more_sel)
                    total_more = min(btns.count(), safe_max)
                    for idx in range(total_more):
                        try:
                            b = btns.nth(idx)
                            if b.is_visible(timeout=200):
                                b.click(timeout=400)
                        except Exception:
                            continue
                    if total_more > 0:
                        page.wait_for_timeout(400)
                        break
                except Exception:
                    continue

            # Trích xuất dữ liệu từng bài đánh giá (giới hạn safe_max)
            cards = page.locator(card_selector)
            total_cards = min(cards.count(), safe_max)
            now_dt = datetime.now()
            scraped_reviews: list[ScrapedReview] = []
            seen_keys: set[tuple[str, str]] = set()

            for i in range(total_cards):
                card = cards.nth(i)
                try:
                    author = _first_text(card, selectors["review_author"], timeout_ms=400) or "Khách Google Maps"
                    star_aria = _first_attr(card, selectors["review_rating"], "aria-label", timeout_ms=400)
                    m_st = _STAR_NUMBER_RE.search(star_aria.replace(",", "."))
                    rating = int(round(float(m_st.group(1)))) if m_st else 5
                    rating = max(1, min(5, rating))

                    rel_time = _first_text(card, selectors["review_time"], timeout_ms=400)
                    review_dt = parse_relative_time_vi(rel_time, now=now_dt)

                    raw_text = _first_text(card, selectors["review_text"], timeout_ms=400)
                    cleaned_text = clean_review_content(raw_text)

                    card_full = ""
                    try:
                        card_full = card.inner_text(timeout=400)
                    except Exception:
                        pass
                    variant = extract_variant_label(card_full)

                    if not cleaned_text:
                        is_star_only = True
                        content_final = "[Chỉ đánh giá sao]"
                    else:
                        is_star_only = False
                        content_final = cleaned_text[:1990]

                    dedup_pair = (author.lower(), content_final.lower() if not is_star_only else f"{rating}_{rel_time}")
                    if dedup_pair in seen_keys:
                        continue
                    seen_keys.add(dedup_pair)

                    scraped_reviews.append(
                        ScrapedReview(
                            author_name=author[:115],
                            rating=rating,
                            review_time=review_dt,
                            content=content_final,
                            variant_label=variant,
                            is_star_only=is_star_only,
                        )
                    )
                except Exception:
                    continue

            return ScrapedPlace(
                product_code=product_code,
                name=place_name[:250],
                address=address[:490],
                source_url=final_url[:990] if final_url else resolved.resolved_url[:990],
                external_rating=external_rating,
                latitude=lat,
                longitude=lng,
                image_url=image_url[:490] if image_url else None,
                reviews=scraped_reviews,
            )
        finally:
            browser.close()
