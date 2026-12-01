# 采集任务去行业、关键词库去分类、商家记录搜索关键词（2026-12-01）

## 结论

分类/行业维度已从产品和数据层彻底移除：

- 关键词库只剩「关键词 + 语言」，不再有国家、分类；
- 采集任务不再记录或选择行业；
- 商家资料库、导出、数据质量、仪表盘不再出现行业；
- 左侧「B2B 行业 / 关键词分类」入口已删除，`/industries` 路由已下线；
- 商家新增 `search_keyword`，记录该商家由哪个关键词搜出；
- 商家列表支持按搜索关键词、按采集任务筛选；
- 完成任务详情直接展示本任务导入的商家。

## 一、关键词库去分类

数据库：

- 删除 `keywords.industry_id`、外键 `fk_keywords_industry` 与含该列的索引；
- 重建索引：`idx_keywords_filters (language_code, is_active)`、`idx_keywords_picker (user_id, is_active, language_code)`；
- 同一用户 + 同一语言 + 同一关键词的重复行合并，任务引用重指向保留行。

代码：

- `KeywordController`：列表、筛选、新增、批量导入、更新、去重全部去掉分类；
- `/keywords` 页面：筛选只剩关键词、语言、状态；表格列为「关键词 / 语言 / 状态 / 操作」；新增与批量导入只选语言；统计卡改为「当前结果 / 启用总数 / 语言数 / 关键词总数」；
- `KeywordSeeder`、`database/seed.php`、`scripts/apply_b2b_taxonomy.php`、`scripts/optimize_b2b_keywords.php` 不再写分类；
- 新租户仍获得 25 条启用关键词。

迁移脚本：`scripts/remove_keyword_category.php`（幂等）

```
Backed up 68 keyword rows to storage/backups/keywords-before-remove-category-20261201-025503.json
Merged 0 duplicate keyword rows.
Dropped foreign key fk_keywords_industry.
Dropped index idx_keywords_filters.
Dropped index idx_keywords_picker.
keywords.industry_id dropped.
idx_keywords_filters recreated.
idx_keywords_picker recreated.
```

## 二、任务与商家去掉行业

- `/jobs/create`：删除行业下拉，提交不带 `industry_id`；选关键词不再带行业；
- `/jobs/batch`：关键词卡片与预览表去掉行业；
- 任务详情：标题区去掉行业；
- 商家列表：去掉行业筛选与行业列，改为「搜索关键词」；
- 商家详情：头部显示关键词，编辑表单删除行业；
- 仪表盘最近商家显示关键词；
- 导出中心：去掉「已采集行业」筛选，CSV 的「行业」列改为「搜索关键词」；
- 数据质量：去掉「缺少行业」指标和面板，质量分改为按电话/官网/邮箱三项计算；
- 导航与路由：删除「B2B 行业 / 关键词分类」入口与 `/industries` 路由（`/industries` 现在 404）；
- 系统设置：去掉「行业分类」健康计数；成员权限说明改为「国家、城市和关键词作为公共字典共享」；
- 查询层：任务列表、任务详情、仪表盘最近任务/商家的 SQL 全部去掉 `industries` 关联。

`scrape_jobs.industry_id`、`businesses.industry_id` 作为历史列保留（旧数据读取兼容），新写入一律为空；`industries` 表保留但不再参与任何业务。

## 三、商家搜索关键词

- 表结构：`businesses.search_keyword VARCHAR(255) NULL`，索引 `idx_businesses_user_keyword (user_id, search_keyword)`；
- 导入：`CsvImporter` 写入 `scrape_jobs.keyword_text` 快照；
- 回填：历史商家从 `business_sources → scrape_jobs.keyword_text` 取最早来源；
- 迁移脚本：`scripts/add_business_search_keyword.php`（幂等）。本地回填 39 家。

## 四、关键词下拉按语言、任务结果、商家筛选

- `/jobs/create` 预设关键词按当前语言显示，切换语言实时过滤（25 条启用词：英语 17、德语 1）；
- 任务详情新增「本任务导入的商家」面板，最多 100 条，支持跳转 `/businesses?job={id}`；
- 商家资料库新增 `keyword`、`job` 两个筛选，可叠加国家、联系方式等条件；
- 关键词下拉不再列关键词库全集，只列当前结果实际出现的 `search_keyword`（带条数），例如按某任务筛选时只显示该任务用到的关键词；已选关键词即使被其他筛选排除也会保留并显示 0 条，避免下拉状态与 URL 不一致。

## 五、改动文件

```
routes/Admin.php
database/schema_mysql.sql
database/seed.php
scripts/remove_keyword_category.php          （新增）
scripts/add_business_search_keyword.php      （新增）
scripts/decouple_keywords_country.php        （兼容分类列已删除的情况）
scripts/apply_b2b_taxonomy.php
scripts/optimize_b2b_keywords.php
app/Services/KeywordSeeder.php
app/Services/CsvImporter.php
app/Services/StatsService.php
app/Modules/Admin/Keywords/Controller/KeywordController.php
app/Modules/Admin/Keywords/View/index.php
app/Modules/Admin/Jobs/Controller/JobController.php
app/Modules/Admin/Jobs/View/create.php
app/Modules/Admin/Jobs/View/batch.php
app/Modules/Admin/Jobs/View/show.php
app/Modules/Admin/Businesses/Controller/BusinessController.php
app/Modules/Admin/Businesses/View/index.php
app/Modules/Admin/Businesses/View/show.php
app/Modules/Admin/Exports/Controller/ExportController.php
app/Modules/Admin/Exports/View/index.php
app/Modules/Admin/Quality/Controller/DataQualityController.php
app/Modules/Admin/Quality/View/index.php
app/Modules/Admin/Dashboard/View/index.php
app/Modules/Admin/Layouts/app.php
app/Modules/Admin/Users/View/index.php
app/Modules/Admin/Settings/Controller/SettingsController.php
app/Modules/Admin/Settings/View/index.php
README.md
```

## 六、线上同步顺序

必须**先上传新代码，再跑数据库脚本**：旧代码依赖 `keywords.industry_id`，列删掉后会报错。

```bash
# 1. 备份业务库
mysqldump -h127.0.0.1 -uroot -p --single-transaction atlas_global > storage/backups/atlas_global-before-keyword-category-$(date +%Y%m%d-%H%M%S).sql

# 2. 商家搜索关键词字段（上一轮改动，未跑过才需要）
php scripts/add_business_search_keyword.php

# 3. 删除关键词分类（本轮）
php scripts/remove_keyword_category.php

# 4. 自检
php scripts/check_deployment.php
```

脚本会各自再导出一份 JSON 备份。`remove_keyword_category.php` 会合并线上可能存在的跨分类重复关键词，并把任务引用重指向保留行。

## 七、验证

- `php tests/run.php`：54 项全过；
- `/keywords` 表头仅「关键词 / 语言 / 状态 / 操作」，无分类筛选；新增德语关键词成功（测试数据已删除）；
- `/industries` 404，导航无分类入口；
- `/businesses`、`/exports`、`/data-quality`、`/jobs/*` 均 200，无 JS 报错；
- 商家按任务筛选 20 条、按关键词筛选 20 / 19 条，结果正确。

## 八、说明

- `industries`、`industry_translations` 表与 `scrape_jobs.industry_id`、`businesses.industry_id` 列未删除，只停止使用，避免破坏历史数据；
- 本次未提交 git，改动保留在工作区。
