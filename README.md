# PHP Log Service

该项目提供一个简单的日志采集与查询系统，支持在同一入口脚本中完成数据写入、聚合统计与结果展示。

## 环境要求

- PHP 7.4 及以上版本（建议使用 PHP 8）
- 可写入的本地文件系统（默认写入 `storage/logs.json`）

## 部署与运行

1. 克隆或下载本仓库。
2. 安装 PHP，并确保命令行可用。
3. 运行内置服务器：
   ```bash
   php -S 0.0.0.0:8000 -t public
   ```
4. 访问 `http://localhost:8000/index.php` 即可看到查询页面。页面加载后会通过 AJAX 请求拉取日志列表与聚合结果。

所有请求共用 `public/index.php`：
- `POST /index.php`：写入日志
- `GET /index.php?api=query`：查询日志（默认以 JSON 返回）
- `GET /index.php`：返回 HTML 查询页面

> 若部署在生产环境，请确保 `storage/` 目录对运行 PHP 的用户可写。

## 日志写入接口

- **URL**：`POST /index.php`
- **参数**：
  - `data`：字符串，记录的详细信息或场馆名
  - `name`：字符串，提交人姓名
  - `ID`：字符串，提交人证件号，仅允许字母、数字、下划线、短横线
  - `ticket_id[]`：至少包含一个值的数组（表单方式）；或在 JSON 请求中使用 `ticket_id` 数组
- **行为**：服务端校验参数并写入 `storage/logs.json`，每条记录会附加服务器当前时间 `created_at`（ISO 8601）和 `date`（`YYYY-MM-DD`）。

### 表单示例

```bash
curl -X POST http://localhost:8000/index.php \
  -d 'data=Science Museum' \
  -d 'name=Alice' \
  -d 'ID=ID123456' \
  -d 'ticket_id[]=TICKET-001' \
  -d 'ticket_id[]=TICKET-002'
```

### JSON 示例

```bash
curl -X POST http://localhost:8000/index.php \
  -H 'Content-Type: application/json' \
  -d '{
        "data": "Science Museum",
        "name": "Alice",
        "ID": "ID123456",
        "ticket_id": ["TICKET-001", "TICKET-002"]
      }'
```

成功时会返回如下响应：

```json
{
  "message": "记录已保存",
  "record": {
    "data": "Science Museum",
    "name": "Alice",
    "ID": "ID123456",
    "ticket_ids": ["TICKET-001", "TICKET-002"],
    "created_at": "2024-06-01T12:00:00+08:00",
    "date": "2024-06-01"
  }
}
```

## 查询接口与聚合统计

- **URL**：`GET /index.php?api=query`
- **可选参数**：
  - `date`：`YYYY-MM-DD`
  - `ticket_id`：门票号（精确匹配）
  - `venue`：场馆名（对应写入时的 `data`）
  - `name`：提交人姓名
  - `ID`：提交人证件号
- **返回**：
  - `records`：符合条件的原始记录列表
  - `aggregations.ticket_daily_venues`：门票在某日访问的场馆数
  - `aggregations.venue_daily_submissions`：场馆在某日的提交次数

### 查询示例

```bash
curl 'http://localhost:8000/index.php?api=query&date=2024-06-01&ticket_id=TICKET-001'
```

示例响应：

```json
{
  "filters": {
    "date": "2024-06-01",
    "ticket_id": "TICKET-001",
    "venue": "",
    "name": "",
    "ID": ""
  },
  "total": 1,
  "records": [
    {
      "data": "Science Museum",
      "name": "Alice",
      "ID": "ID123456",
      "ticket_ids": ["TICKET-001", "TICKET-002"],
      "created_at": "2024-06-01T12:00:00+08:00",
      "date": "2024-06-01"
    }
  ],
  "aggregations": {
    "ticket_daily_venues": [
      {
        "date": "2024-06-01",
        "ticket_id": "TICKET-001",
        "venue_count": 1
      }
    ],
    "venue_daily_submissions": [
      {
        "date": "2024-06-01",
        "venue": "Science Museum",
        "submission_count": 1
      }
    ]
  }
}
```

## 前端页面

访问 `GET /index.php` 会返回一个包含查询表单与结果表格的 HTML 页面。页面会自动发起 AJAX 请求并展示聚合数据，便于手动核查或演示。

## 数据文件

所有记录默认保存在 `storage/logs.json`。可定期备份或迁移至数据库，如需自定义路径可修改 `public/index.php` 中的 `STORAGE_PATH` 常量。
