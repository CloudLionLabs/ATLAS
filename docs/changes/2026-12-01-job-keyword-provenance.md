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
- 新租户改为默认获得 2 条启用示例关键词（food distributors / freight forwarders），可修改或删除。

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

## 四、采集页全球城市搜索

- 单任务采集页把原来的「搜索城市输入框 + 城市节点下拉」合并为一个控件：可见的是可输入、可下拉的城市输入框，右侧带展开箭头；`region_id` 改为隐藏字段，只作为表单提交的数据载体；
- 数据来自 `storage/geo.sqlite` 的 70,143 个城市，中英文名均可搜索；输入经 `/api/cities?q=...&country=...` 返回最多 40 条建议，选中即写入 `region_id=geo:<id>`、经纬度与地址，提交时由 `resolveRegionSelection()` 解析为地区节点；
- 选择国家后自动加载该国 400 个热门城市，并把前 40 个填入下拉；输入框聚焦但列表为空时再补拉一次，因此「不输入也能点开下拉」；
- 当前国家搜不到时自动回退为全球搜索；选中其它国家城市会自动切换表单里的国家，并提示已选城市；
- 反向地理编码、地图点选仍会同步城市输入框；手点地图会清空已选城市，切国家也会清空；
- 布局重构：地图右侧只保留「位置锁定」读数（识别地址、经纬度、扫描面积、覆盖级别、缩放/半径、定位按钮）；国家、城市、经纬度、半径、缩放、网格覆盖、任务名称、关键词、语言、深度、时长、邮箱全部集中到地图下方一个「位置与任务」面板，桌面端三列排布，成对字段同排；提交预览与最近任务仍在右下栏。

## 五、关键词下拉按语言、任务结果、商家筛选

- `/jobs/create` 预设关键词按当前语言显示，切换语言实时过滤（25 条启用词：英语 17、德语 1）；
- 任务详情新增「本任务导入的商家」面板，最多 100 条，支持跳转 `/businesses?job={id}`；
- 商家资料库新增 `keyword`、`job` 两个筛选，可叠加国家、联系方式等条件；
- 关键词下拉不再列关键词库全集，只列当前结果实际出现的 `search_keyword`（带条数），例如按某任务筛选时只显示该任务用到的关键词；已选关键词即使被其他筛选排除也会保留并显示 0 条，避免下拉状态与 URL 不一致。

## 六、改动文件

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
resources/css/app.css                        （新增 .keyword-select 紧凑下拉）
public/assets/app.css                        （Tailwind 重新编译）
app/Modules/Admin/Settings/Controller/SettingsController.php
app/Modules/Admin/Settings/View/index.php
README.md
```

## 七、线上同步顺序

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

## 八、验证

- `php tests/run.php`：54 项全过；
- `/keywords` 表头仅「关键词 / 语言 / 状态 / 操作」，无分类筛选；新增德语关键词成功（测试数据已删除）；
- `/industries` 404，导航无分类入口；
- `/businesses`、`/exports`、`/data-quality`、`/jobs/*` 均 200，无 JS 报错；
- 商家按任务筛选 20 条、按关键词筛选 20 / 19 条，结果正确；
- 采集页城市：英国下搜 `Penzance`/`Manchester` 均命中并定位；选中后 `region_id` 为 `geo:<id>`，经纬度正确；切国家会清空城市；保存草稿后任务 `region_id`、国家正确（测试任务已删除）；
- 单一控件可用：可见输入框 + 隐藏 `region_id`；下拉前 40 个热门城市、聚焦补拉、选中回填、地图点选/逆地理回填均已验证；
- 布局在 1500px 与 390px 宽度下均无横向溢出；桌面端参数区从 967px 压缩到约 914px，城市与搜索合并后不再出现两个输入框，无 JS 报错。

## 九、国家与地区改为城市库直读

- 左侧点击国家后，右侧不再显示 `regions` 手工维护的「常用城市」，改为直接读取 `storage/geo.sqlite` 的全球城市库；
- 城市列表按人口降序、每页 100 条分页，支持在当前国家内按中英文城市名搜索；
- 页头「城市库」统计为 70,143，左列每个国家的城市数也改为城市库计数，不再显示手工节点数；
- 删除「添加城市节点」表单和节点编辑入口；国家页只保留国家配置维护；
- 城市行可直接带坐标进入采集页：`/jobs/create?country=<id>&city=<geo_city_id>`；采集页支持 `city` 参数，选中值写成 `region_id=geo:<id>`，并跳过首次逆地理，避免伦敦被改写成相邻行政区；
- 商家资料库的国家筛选改为只列当前账号实际有商家的国家（`businesses.country_id` 去重），不再列全部国家；
- 电话、官网、邮箱三组筛选由分段按钮改为下拉（全部 / 有 / 无），选中即自动提交，和评分、完整度筛选保持一致；
- 国家、关键词、采集任务三个下拉改为完整互相关联：每个下拉都排除自身条件、套用另外两个下拉和联系方式/评分/完整度等筛选，只保留当前结果里真实存在的选项；选中后即提交并局部刷新，不再清空已选值；
- 例如选关键词后，国家下拉只留该关键词出现过的国家，任务下拉只留产出过该关键词的任务；选任务后，关键词下拉只留该任务用过的关键词；
- 商家资料库筛选改为 AJAX 局部刷新：只替换筛选面板和结果表，不再整页 reload，选择下拉、点“应用”、清除筛选和分页都不会闪白；地址栏与浏览器前进/后退同步。

涉及文件：`app/Services/GeoCities.php`、`app/Modules/Admin/Countries/Controller/CountryController.php`、`app/Modules/Admin/Countries/View/index.php`、`app/Modules/Admin/Jobs/Controller/JobController.php`、`app/Modules/Admin/Jobs/View/create.php`、`app/Modules/Admin/Businesses/Controller/BusinessController.php`、`README.md`。

## 十、B2B 关键词租户隔离、默认示例与编辑删除

- `keywords.user_id` 原本已存在，列表、去重、任务预设、批量任务和 API 全部按当前 `user_id` 查询；本轮补强更新/删除时的 `WHERE id = ? AND user_id = ?` 校验，跨租户猜 ID 无法修改或删除；
- `KeywordSeeder::seedForUser()` 改为只在租户词库完全为空时写入 2 条示例（`food distributors`、`freight forwarders`），重复执行不会给已有租户追加示例；
- 「按语言」统计改为跟随当前状态/搜索条件动态计算：`status=active` 时各语言数量和「全部」合计只统计启用词，不再显示仅有停用词的语言；选中的语言即使被筛到 0 条也会保留，避免下拉与 URL 脱节；
- 词库页新增编辑入口：`/keywords?edit=<id>` 在右侧表单预填关键词、语言、状态、备注，提交到 `POST /keywords/{id}`；更新时校验长度和「用户 + 语言 + 关键词」去重，并排除自身；
- 每行新增删除按钮，提交到 `POST /keywords/{id}/delete`，带确认提示；删除只影响当前租户，任务上的 `keyword_id` 依赖外键 `ON DELETE SET NULL` 自动解除，历史商家和 `search_keyword` 不受影响；
- 已有租户词库保持不变，不做裁剪；只有新建租户或空词库租户会得到 2 条示例。

涉及文件：`app/Services/KeywordSeeder.php`、`app/Modules/Admin/Keywords/Controller/KeywordController.php`、`app/Modules/Admin/Keywords/View/index.php`、`app/Support/icons.php`、`routes/Admin.php`、`tests/run.php`、`README.md`。

## 十一、说明

- `industries`、`industry_translations` 表与 `scrape_jobs.industry_id`、`businesses.industry_id` 列未删除，只停止使用，避免破坏历史数据；
- 本次未提交 git，改动保留在工作区。

## 十二、采集页关键词区域宽度再平衡

- 「搜索关键词」由占两列改为整行（桌面三列全宽），输入框与预设下拉各占一半宽度（1500px 视口下各约 363px），长法语/意大利语关键词不再被窄下拉截断；
- 「采集深度」「最大时长」「提取邮箱」下移组成独立一行，各占一列；邮箱开关文案压缩为 13px/11px 并截断副标题，避免一列宽度下换行撑高；
- 1500px 视口下关键词输入与预设下拉各约 363px；390px 下恢复上下堆叠，无横向溢出、无 JS 报错。

涉及文件：`app/Modules/Admin/Jobs/View/create.php`、`resources/css/app.css`、`public/assets/app.css`。

### 预设关键词下拉按语言过滤

- 下拉只显示与上方「搜索语言」一致的启用预设词，不再跨语言混排；切换语言时立即重新过滤，已选词不属于新语言时清空下拉。
- 该语言没有预设词时，占位文案改为「该语言暂无预设关键词」，避免看起来像词库为空；上方关键词输入框仍可直接手填。
- 选择预设词时仍自动同步「搜索语言」为该词语言，国家和城市节点保持不变。

### 全局任务同步

- 外部任务同步从页面内逻辑提升到全局 `public/assets/js/app.js`：只要当前账号有 `running / submitted` 且带外部任务 ID 的任务，任意后台页面都会每 10 秒调用 `/api/jobs/active`，再逐个 POST `/jobs/{id}/sync`，不依赖用户停留在任务列表或详情页。
- 同步完成后广播 `atlas:jobs-synced` 事件；批次列表和扁平列表监听该事件局部刷新 `#jobs-live-content`，页面隐藏时暂停，回到前台立即同步。
- 任务详情页不再自己提交同步表单，只每 15 秒刷新一次页面展示进度；同步由全局轮询负责，状态进入 `completed / partial / empty / failed` 后详情页脚本消失，刷新停止。
