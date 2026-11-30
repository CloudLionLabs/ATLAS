# 改动说明：关键词库解除国家关联 + 城市库扩到人口 5000

日期：2026-11-30

## 1. B2B 关键词库不再关联国家

关键词只保留 **分类（行业）+ 语言** 两个维度，国家完全交给任务选点或批量任务。

### 数据库

- `keywords` 表删除 `country_id` 列、`fk_keywords_country` 外键和基于国家的索引。
- 新索引：`idx_keywords_filters (industry_id, language_code, is_active)`、`idx_keywords_picker (user_id, is_active, industry_id, language_code)`。
- 迁移脚本 `scripts/decouple_keywords_country.php`：
  - 先把全部关键词导出到 `storage/backups/keywords-before-decouple-*.json`；
  - 合并「同用户 + 同分类 + 同语言 + 同关键词」的重复行，引用被删行的 `scrape_jobs.keyword_id` 自动改指向保留行；
  - 再执行 DDL，可重复运行。
- `database/schema_mysql.sql` 同步更新，新库直接按新结构建表。

### 页面与接口

- `/keywords`：
  - 去掉「国家」筛选、国家列、新增/批量导入里的国家下拉；
  - 新增「按语言」标签条，显示每种语言的关键词数量，点击即按语言筛选；
  - 列表列改为：关键词 / 分类 / 语言 / 状态 / 操作；
  - 统计卡改为：当前结果 / 启用总数 / 语言数 / 已关联分类。
- 去重规则改为「分类 + 语言 + 关键词」；新增、批量导入、编辑统一按此判断。
- `/jobs/create`：关键词下拉只显示关键词文本，选中只填关键词/分类/语言，不再改国家、城市和坐标（上一轮已改，本轮口径统一）。
- `/jobs/batch`：关键词列表不再显示国家；因为词库没有国家，**批量预览必须显式选择覆盖国家或城市节点**，否则提示「请选择覆盖国家或城市节点」；只选城市节点时会自动带出所属国家。
- 关键词种子：`KeywordSeeder`、`database/seed.php`、`scripts/apply_b2b_taxonomy.php` 都忽略 taxonomy 里的 ISO2，按关键词去重，单租户仍是 25 条启动词。

涉及文件：

- `database/schema_mysql.sql`
- `database/seed.php`
- `scripts/decouple_keywords_country.php`（新增）
- `scripts/apply_b2b_taxonomy.php`
- `scripts/optimize_b2b_keywords.php`
- `app/Services/KeywordSeeder.php`
- `app/Modules/Admin/Keywords/Controller/KeywordController.php`
- `app/Modules/Admin/Keywords/View/index.php`
- `app/Modules/Admin/Jobs/Controller/JobController.php`
- `app/Modules/Admin/Jobs/View/batch.php`
- `README.md`

## 2. 城市节点库升级到 cities5000

原来的城市库只收人口 ≥15,000 的城市，较小城镇缺失，例如澳大利亚 313 个、爱尔兰 43 个。现升级为 GeoNames `cities5000`（人口 ≥5,000）。

- 城市数：34,249 → **70,143**；数据库约 9.8 MB → 17 MB。
- 典型国家：美国 3,410→7,562、澳大利亚 313→1,495、爱尔兰 43→152、新西兰 58→238、英国 866→1,915、德国 1,142→3,111。
- 单国下拉上限 5,000 → 10,000，避免美国（7,562）被截断。
- 中文名：继续使用 `city_names_zh.php`，并对没有中文条目的城市从 GeoNames 别名里取纯汉字名称，再用 ICU 统一转成简体（如 圖盧茲→图卢兹）。当前有中文名的城市 11,300 → 19,560，其余新城市显示英文/本地名。
- 导入脚本支持数据集参数：`php scripts/import_geonames_cities.php storage/geo/cities5000.zip cities5000`，也支持 `cities15000` / `cities1000`。
- 旧库已备份到 `storage/backups/geo-before-cities5000-*.sqlite`。

涉及文件：

- `scripts/import_geonames_cities.php`（新增数据集参数、中文名简体化与别名回退）
- `app/Modules/Admin/Api/Controller/ApiController.php`（城市上限 10,000）
- `app/Services/GeoCities.php`（同上）
- `app/Modules/Admin/Jobs/View/create.php`（请求上限 10,000）
- `README.md`
- 数据：`storage/geo.sqlite`、`storage/geo/cities5000.zip`

## 验证

- `php tests/run.php`：54 项全部通过（含「新租户获得 25 条关键词」）。
- 迁移脚本二次运行输出「already removed」，幂等。
- 浏览器实测：
  - `/keywords` 无国家筛选/国家列，语言标签可用，新增「德语」关键词后按德语筛选生效；
  - `/jobs/batch` 未选国家时被表单拦截，选择国家后预览生成成功；
  - `/jobs/create` 选美国加载 7,555 个城市选项、澳大利亚 1,493、爱尔兰 152。

## 未提交

按约定不做 git commit，改动保留在工作区。
