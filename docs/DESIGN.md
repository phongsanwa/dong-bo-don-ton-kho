# Thiết kế kỹ thuật

[SRS](SRS.md) nói hệ thống phải làm gì. Tài liệu này nói tôi làm thế nào và vì sao. Mã BR, FR, AS, NFR lấy từ SRS.

## 1. Tổng quan

Hệ thống dùng Laravel 12 và PostgreSQL (Supabase), chạy trên Render bằng `Dockerfile`. Đơn được nạp bằng lệnh `orders:import` (`ImportOrders::handle`). Sáu trang Blade trong `DashboardController` chỉ đọc dữ liệu, sau đăng nhập (FR-13 đến FR-19). Tồn chỉ đổi ở hai nơi: `OrderProcessor` và `InitialStockSeeder` (tồn đầu kỳ).

## 2. Mô hình dữ liệu

```mermaid
erDiagram
    products ||--o{ inventory : "sku"
    warehouses ||--o{ inventory : "warehouse"
    warehouses ||--o{ orders : "warehouse"
    orders ||--o{ order_items : "order_id"
    products ||--o{ order_items : "sku"
    inventory ||--o{ stock_movements : "sku, warehouse"
    orders |o--o{ stock_movements : "order_id"
    users |o..o{ sessions : "user_id, không có khoá ngoại"

    products {
        varchar sku PK
        varchar name
        bigint price
    }
    warehouses {
        varchar code PK
        varchar name
    }
    inventory {
        varchar sku PK, FK
        varchar warehouse PK, FK
        int qty "CHECK qty >= 0"
        int min_qty
    }
    orders {
        bigint id PK
        varchar channel UK "duy nhất cùng external_id"
        varchar external_id UK "duy nhất cùng channel"
        varchar warehouse FK
        varchar status "CHECK accepted, rejected, cancelled, returned"
        timestamptz ordered_at
        timestamptz closed_at "có thể trống"
        bigint total
        jsonb shortages "có thể trống"
    }
    order_items {
        bigint id PK
        bigint order_id FK
        varchar sku FK
        int qty "CHECK qty > 0"
        bigint price
    }
    stock_movements {
        bigint id PK
        varchar sku FK, UK "FK ghép với warehouse"
        varchar warehouse FK
        int delta
        varchar reason UK "duy nhất cùng order_id và sku"
        bigint order_id FK, UK "trống với tồn đầu kỳ"
        timestamptz created_at
    }
    import_log {
        bigint id PK
        varchar channel
        varchar external_id "có thể trống"
        varchar result
        text reason "có thể trống"
        jsonb raw
        timestamptz created_at
        varchar event_type "có thể trống"
        timestamptz occurred_at "có thể trống"
    }
    users {
        bigint id PK
        varchar email UK
        varchar password
    }
    sessions {
        varchar id PK
        bigint user_id "có thể trống"
        text payload
        int last_activity
    }
```

- `products`, `warehouses`: danh mục sản phẩm và hai kho.
- `inventory`: tồn hiện tại và mức tối thiểu của từng cặp (mã, kho).
- `orders`: mỗi khoá đơn một dòng. Đơn bị từ chối lưu các dòng thiếu ở `shortages` (FR-08).
- `order_items`: các dòng sản phẩm của đơn.
- `stock_movements`: sổ kho, ghi mọi lần tồn thay đổi.
- `import_log`: nội dung gốc và kết quả của từng sự kiện (FR-04). Không có khoá ngoại, nên lưu được cả dữ liệu lỗi.
- `users`, `sessions`: đăng nhập. Phiên mặc định lưu ở database (`config/session.php`), nên còn sau khi khởi động lại (NFR-08).

Hai view: `low_stock` (FR-12) và `revenue_daily` (FR-18, AS-07). Tất cả nằm trong `database/migrations`.

## 3. Luồng xử lý một sự kiện

```mermaid
flowchart TD
    A["Đọc đủ 3 file JSON"] --> B["Adapter của từng kênh chuẩn hoá<br>giờ về Asia/Ho_Chi_Minh"]
    B -->|"dữ liệu lỗi"| X["Ghi import_log: invalid"]
    B --> C["Gộp 3 kênh, sắp theo<br>thời điểm, kênh, vị trí trong file"]
    C --> D["Mở transaction cho từng sự kiện"]
    D --> E["Khoá theo đơn: pg_advisory_xact_lock"]
    E --> F{"Loại sự kiện?"}
    F -->|"tạo"| G{"Đơn đã có?"}
    G -->|"có"| DUP["Bản trùng: duplicate"]
    G -->|"chưa"| H["Khoá các dòng tồn theo thứ tự mã"]
    H -->|"mã lạ: huỷ transaction"| X
    H --> I{"Huỷ/hoàn đã tới trước?"}
    I -->|"có"| J["Lưu đơn cancelled hoặc returned<br>không trừ tồn: ignored"]
    I -->|"không"| K{"Đủ tồn mọi dòng?"}
    K -->|"đủ"| L["Lưu đơn, trừ tồn,<br>ghi stock_movements: accepted"]
    K -->|"thiếu"| M["Lưu đơn rejected<br>và từng dòng thiếu"]
    F -->|"huỷ/hoàn"| N{"Đơn đang accepted?"}
    N -->|"có"| O["Cộng lại theo order_items,<br>ghi stock_movements: restocked"]
    N -->|"không"| P["Không đổi tồn: ignored"]
    DUP --> Z["Ghi import_log, rồi commit"]
    J --> Z
    L --> Z
    M --> Z
    O --> Z
    P --> Z
```

Thiếu một file thì lệnh dừng, chưa xử lý đơn nào. Sự kiện lỗi chỉ bị ghi `invalid`, các sự kiện khác vẫn chạy (FR-05). Nhật ký, đơn và tồn nằm chung một transaction, nên không bị dở dang (BR-05, `OrderProcessor::process`). Khi huỷ/hoàn, tôi cộng lại theo `order_items` và kho của đơn đã lưu, không theo nội dung sự kiện huỷ (FR-09, AS-06, `handleClose`).

## 4. Quyết định thiết kế

**a. Chặn tồn âm ngay trong database (BR-01)**
- **Vì sao:** PHP đã kiểm tra tồn trước khi trừ. Nhưng code có thể sai, hoặc có người sửa thẳng database. `CHECK` chặn được cả hai.
- **Đánh đổi:** khi `CHECK` bắt lỗi, lệnh nạp dừng hẳn. Nạp lại vẫn an toàn (BR-07).
- **Nơi thực hiện:** `inventory_qty_not_negative` trong migration `create_inventory_tables`.

**b. Có sổ kho bên cạnh số tồn (BR-04)**
- **Vì sao:** sổ cho biết đơn nào đã làm tồn thay đổi. Tồn đầu kỳ cũng là một dòng sổ (`opening`), nên tồn hiện tại bằng tổng `delta`.
- **Đánh đổi:** phải ghi hai bảng. Database không tự ép hai bên khớp, chỉ có test kiểm tra.
- **Nơi thực hiện:** `OrderProcessor::moveStock`, `InitialStockSeeder::run`.

**c. Khoá duy nhất `(channel, external_id)` (BR-02)**
- **Vì sao:** hai kênh có thể trùng mã đơn, nên khoá gồm cả kênh. Nếu code bỏ sót bản trùng, database từ chối dòng `orders` thứ hai trước khi tồn bị trừ.
- **Đánh đổi:** đây là lớp chặn cuối, chỉ báo lỗi. `handleNew` vẫn phải tự nhận ra bản trùng.
- **Nơi thực hiện:** `unique(['channel', 'external_id'])` của bảng `orders`.

**d. Khoá theo đơn, rồi khoá dòng tồn (BR-06)**
- **Vì sao:** đơn mới chưa có dòng nào để khoá, nên tôi dùng advisory lock theo `kênh:mã đơn`. Sau đó `lockForUpdate` giữ các dòng tồn, để hai đơn không cùng lấy món cuối.
- **Tránh deadlock:** luôn khoá đơn trước, tồn sau. Dòng tồn được khoá theo thứ tự mã (`orderBy('sku')`), khi cộng lại cũng vậy (`ksort`).
- **Đánh đổi:** các đơn chung mã và kho phải chờ nhau. Advisory lock chỉ có tác dụng với code đi qua `OrderProcessor`.
- **Nơi thực hiện:** `OrderProcessor::process`, `handleNew`, `moveStock`.

**e. Huỷ/hoàn tới trước lượt tạo (AS-04)**
- **Vì sao:** nếu quên lượt huỷ, lượt tạo tới sau sẽ trừ tồn cho một đơn đã huỷ. Vì vậy `handleNew` tìm lượt huỷ trong `import_log`, kể cả của lần nạp trước, rồi lưu đơn là `cancelled` hoặc `returned`, không trừ tồn.
- **Đánh đổi:** xoá dòng cũ của `import_log` có thể làm sai kết quả. Cách khác là tạo sẵn đơn khi lượt huỷ tới, nhưng lúc đó chưa biết giờ đặt. [CẦN XÁC NHẬN]
- **Nơi thực hiện:** `OrderProcessor::handleNew`; migration `add_event_to_import_log`.

**f. Thứ tự cố định khi trùng thời điểm (FR-03, AS-02)**
- **Vì sao:** khi sắp hết hàng, đơn xử lý trước được nhận. Tôi sắp theo thời điểm, rồi Shopee, TikTok, Website, rồi vị trí trong file. Đọc file nào trước cũng ra cùng kết quả.
- **Đánh đổi:** khi trùng giờ, Shopee luôn được ưu tiên. Đây là quy ước kỹ thuật, không phải ưu tiên kinh doanh. [CẦN XÁC NHẬN]
- **Nơi thực hiện:** `ImportOrders::handle` (`usort` và `$rank`).

## 5. Kiểm chứng

Test chạy trên database riêng `dong_bo_test` (`phpunit.xml`), không dùng Supabase. `GoldenTest` so kết quả với `tests/expected.json` và so tồn với sổ kho sau từng sự kiện. `ConcurrencyTest` chạy hai tiến trình nạp thật, tranh nhau một đơn và món hàng cuối. Chương trình độc lập `verification/calc.py` cho cùng kết quả: 23 đơn bị từ chối, 12 bản trùng, 40 ô tồn cuối kỳ. Nó không mô phỏng AS-04; phần đó có test riêng trong `OrderProcessorTest` và `ImportOrdersTest`.

## 6. Giới hạn và hướng production

Danh sách đầy đủ ở [Phạm vi cho bản production](SRS.md#phạm-vi-cho-bản-production). Các điểm chính về thiết kế:

- Nạp từ file bằng lệnh, chưa có webhook và hàng đợi. `OrderProcessor` nhận từng sự kiện nên dùng lại được.
- Thứ tự thời gian chỉ bảo đảm trong một lần nạp.
- Mỗi sự kiện là một transaction với nhiều truy vấn, nên nạp chậm khi database ở xa.
- Tồn mới chưa được gửi ngược lên sàn.
