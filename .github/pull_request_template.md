## Liên kết Issue
Closes #

## Tóm tắt thay đổi
- 

## Cách kiểm thử thực tế
```bash
# Dán các lệnh đã chạy để kiểm chứng thay đổi
```

## Checklist trước khi gộp (Merge)
- [ ] Mã nguồn hoàn chỉnh, không còn `TODO` hoặc dữ liệu nhạy cảm (`.env`, API key).
- [ ] `.env.example` vẫn giữ mặc định `PROVIDER=local`.
- [ ] Đã chạy `tests/sql/check_constraints.sql` (10/10 `PASS`) nếu có thay đổi SQL.
- [ ] Đã chạy `PROVIDER=mock pytest` xanh 100% nếu có thay đổi dịch vụ Python.
- [ ] Đã cập nhật `README.md` (Nhật ký tiến độ, hướng dẫn chạy, kết quả kiểm thử).
