# Hướng dẫn đóng góp (Contributing Guide)

Cảm ơn bạn đã tham gia đóng góp cho dự án **Customer Feedback Analyzer (ABSA)** — Bài tập lớn môn *Phát triển phần mềm mã nguồn mở*.

## 1. Quy trình làm việc chuẩn (Issue -> Branch -> PR)
1. **Tạo Issue:** Mở Issue mới từ mẫu *Bug Report* hoặc *Feature Request* để mô tả rõ bài toán hoặc lỗi cần xử lý.
2. **Tạo nhánh từ `main`:**
   - Tính năng mới: `feat/<tên-ngắn>` (ví dụ: `feat/phase-01-foundation`, `feat/csv-import`)
   - Sửa lỗi: `fix/<tên-ngắn>` (ví dụ: `fix/evidence-offset-emoji`)
   - Tài liệu / cấu hình: `docs/<tên-ngắn>`, `chore/<tên-ngắn>`
3. **Quy ước thông điệp Commit (Conventional Commits):**
   - `feat(ai): thêm bộ hậu kiểm tách nhãn khen chê cùng chủ đề`
   - `feat(db): bổ sung ràng buộc UNIQUE đa nhãn cho review_labels`
   - `fix(php): giữ nguyên dữ liệu khi thử lại phân tích lỗi`
   - `test(e2e): kiểm thử ca Máy chạy nhanh nhưng pin yếu`
   - `docs: cập nhật nhật ký tiến độ và log kiểm thử README`
4. **Mở Pull Request (PR):** Điền đầy đủ biểu mẫu PR, liên kết Issue (`Closes #<id>`), đảm bảo toàn bộ kiểm thử tự động đều đạt trước khi gộp vào `main`.

## 2. Quy tắc bất biến khi đóng góp mã nguồn
- **Không đẩy thông tin nhạy cảm & trọng số mô hình:** Tuyệt đối không commit file `.env`, khóa API hoặc thư mục trọng số mô hình (`*.safetensors`, `hf_cache/`).
- **Giữ cấu hình mặc định offline:** `.env.example` luôn phải đặt `PROVIDER=local` để người chấm hoặc người dùng mới chạy thử offline không cần API key.
- **Bảo toàn luật nghiệp vụ ABSA:** Không gộp khen + chê thành `Neutral`; luôn giữ offset `evidence` khớp với câu gốc (`text[start:end] == evidence`); không ghi đè nhãn đã được người dùng xác nhận (`is_confirmed = 1`).
- **Cập nhật `README.md`:** Mọi PR thay đổi hành vi, API hoặc CSDL bắt buộc cập nhật lược đồ, hướng dẫn chạy và Nhật ký tiến độ trong `README.md`.

## 3. Kiểm thử bắt buộc trước khi gửi PR
Chạy các lệnh sau trên môi trường Ubuntu WSL2 và đảm bảo 100% thành công:

```bash
# 1. Kiểm tra ràng buộc CSDL MySQL
mysql -u feedback_user -p123456 feedback_db < database/schema.sql
mysql -u feedback_user -p123456 feedback_db < database/seed_sample.sql
mysql -u feedback_user -p123456 feedback_db < tests/sql/check_constraints.sql

# 2. Kiểm tra dịch vụ AI Python
cd python-service
source .venv/bin/activate
PROVIDER=mock python -m pytest -v
```
