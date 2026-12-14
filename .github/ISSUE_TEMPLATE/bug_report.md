---
name: Báo lỗi (Bug Report)
about: Báo cáo lỗi chức năng, sai lệch nhãn cảm xúc/bằng chứng hoặc lỗi kết nối PHP - Python - MySQL
title: "[BUG] "
labels: bug
assignees: ''
---

## 1. Mô tả lỗi
Mô tả ngắn gọn, rõ ràng lỗi đang gặp phải.

## 2. Các bước tái hiện
1. Thiết lập cấu hình `PROVIDER=...`
2. Gửi câu nhận xét / thao tác tại màn hình `...`
3. Bấm nút `...`
4. Quan sát lỗi hiển thị

## 3. Kết quả kỳ vọng
Mô tả hành vi đúng theo đặc tả nghiệp vụ (ví dụ: tách 2 nhãn `Positive` + `Negative`, không tạo bản ghi trùng khi Thử lại...).

## 4. Kết quả thực tế & Log
Dán thông báo lỗi trên giao diện, phản hồi JSON hoặc log từ terminal (lưu ý xóa khóa API nếu có):

```text
Dán log tại đây
```

## 5. Môi trường
- Hệ điều hành: (ví dụ: Ubuntu 24.04 WSL2)
- Chế độ `PROVIDER`: (`local` / `gemini` / `mock`)
- Phiên bản PHP / Python / MySQL:
