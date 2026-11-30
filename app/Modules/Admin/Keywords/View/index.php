<?php
$filterQuery = array_filter([
    'industry' => $filters['industryId'] ?: null,
    'lang' => $filters['lang'],
    'status' => $filters['status'],
    'q' => $filters['q'],
], static fn ($v) => $v !== '' && $v !== null);
$total = count($keywords);
$languageCount = count($languageStats ?? []);
$languageOptions = ['en' => '英语', 'zh' => '中文', 'ja' => '日语', 'de' => '德语', 'fr' => '法语', 'es' => '西班牙语', 'pt' => '葡萄牙语', 'it' => '意大利语', 'nl' => '荷兰语', 'ar' => '阿拉伯语', 'ko' => '韩语', 'ru' => '俄语', 'pl' => '波兰语', 'tr' => '土耳其语', 'id' => '印度尼西亚语', 'th' => '泰语', 'vi' => '越南语', 'hi' => '印地语'];
?>
<section class="reveal mb-7">
    <div class="flex flex-col gap-5 xl:flex-row xl:items-end xl:justify-between">
        <div>
            <div class="eyebrow-live mb-3"><span class="terminal-dot"></span> 关键词库 / 多语言搜索词</div>
            <h1 class="page-title">B2B <span class="text-signal">关键词库</span></h1>
            <p class="page-subtitle">当前账号的独立关键词库。关键词与国家无关，可按 B2B 分类和语言维护；选国家、城市只发生在任务选点环节。</p>
        </div>
        <a href="/jobs/batch" class="btn btn-primary"><?= icon('layers') ?> 批量生成任务</a>
    </div>
</section>

<div class="reveal reveal-delay-1 mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] px-4 py-3"><div class="font-mono text-[11px] uppercase tracking-[0.16em] text-slate-600">当前结果</div><div class="mt-2 font-display text-2xl font-semibold text-white"><?= fmt_number($total) ?></div></div>
    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] px-4 py-3"><div class="font-mono text-[11px] uppercase tracking-[0.16em] text-slate-600">启用总数</div><div class="mt-2 font-display text-2xl font-semibold text-signal"><?= fmt_number($activeCount) ?></div></div>
    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] px-4 py-3"><div class="font-mono text-[11px] uppercase tracking-[0.16em] text-slate-600">语言数</div><div class="mt-2 font-display text-2xl font-semibold text-electric"><?= fmt_number($languageCount) ?></div></div>
    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] px-4 py-3"><div class="font-mono text-[11px] uppercase tracking-[0.16em] text-slate-600">已关联分类</div><div class="mt-2 font-display text-2xl font-semibold text-plasma"><?= fmt_number($industryCount) ?></div></div>
</div>

<div class="reveal reveal-delay-1 mb-4 flex flex-wrap items-center gap-2">
    <span class="font-mono text-[11px] uppercase tracking-[0.16em] text-slate-600">按语言</span>
    <?php
    $langBase = array_filter(['industry' => $filters['industryId'] ?: null, 'status' => $filters['status'], 'q' => $filters['q']], static fn ($v) => $v !== '' && $v !== null);
    ?>
    <a href="/keywords?<?= e(http_build_query($langBase)) ?>" class="tag <?= $filters['lang'] === '' ? 'tag-signal' : '' ?>">全部 <?= fmt_number(array_sum(array_map(static fn ($l) => (int) $l['total'], $languageStats ?? []))) ?></a>
    <?php foreach (($languageStats ?? []) as $l): ?>
        <?php $chipQuery = array_filter($langBase + ['lang' => $l['language_code']], static fn ($v) => $v !== '' && $v !== null); ?>
        <a href="/keywords?<?= e(http_build_query($chipQuery)) ?>" class="tag <?= $filters['lang'] === $l['language_code'] ? 'tag-signal' : '' ?>"><?= e(language_name($l['language_code'])) ?> <?= fmt_number((int) $l['total']) ?></a>
    <?php endforeach; ?>
</div>

<div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
    <section class="panel reveal reveal-delay-2 xl:col-span-8">
        <div class="panel-head">
            <div><div class="eyebrow mb-1">关键词清单</div><h2 class="panel-title"><?= icon('key', 'h-4 w-4 text-signal') ?> 搜索词清单</h2></div>
            <span class="font-mono text-[11px] uppercase tracking-wider text-slate-600"><?= fmt_number($total) ?> 条结果</span>
        </div>
        <div class="border-b border-white/[0.06] p-3">
            <form method="get" action="/keywords" class="space-y-2">
                <div class="flex flex-wrap gap-2">
                    <div class="relative min-w-[180px] flex-1">
                        <?= icon('search', 'pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-600') ?>
                        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="搜索关键词…" class="input !pl-9">
                    </div>
                    <select name="industry" class="select !w-auto min-w-[130px]">
                        <option value="">全部分类</option>
                        <?php foreach ($industries as $i): ?><option value="<?= (int) $i['id'] ?>" <?= (int) $filters['industryId'] === (int) $i['id'] ? 'selected' : '' ?>><?= e(industry_name_display((int) $i['id'], $i['name'])) ?></option><?php endforeach; ?>
                    </select>
                    <select name="lang" class="select !w-auto min-w-[100px]">
                        <option value="">全部语言</option>
                        <?php foreach ($languages as $l): ?><option value="<?= e($l['language_code']) ?>" <?= $filters['lang'] === $l['language_code'] ? 'selected' : '' ?>><?= e(language_name($l['language_code'])) ?></option><?php endforeach; ?>
                    </select>
                    <select name="status" class="select !w-auto min-w-[100px]" data-auto-submit>
                        <option value="">全部状态</option>
                        <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>已启用</option>
                        <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>已停用</option>
                    </select>
                    <button class="btn btn-secondary"><?= icon('filter', 'h-3.5 w-3.5') ?></button>
                </div>
                <?php if ($filterQuery): ?><a href="/keywords" class="inline-block font-mono text-[11px] uppercase tracking-wider text-slate-600 hover:text-signal">清除筛选</a><?php endif; ?>
            </form>
        </div>
        <?php if (!$keywords): ?>
            <div class="empty py-12"><div class="empty-icon"><?= icon('key', 'h-6 w-6') ?></div><div class="text-[15px] text-slate-400"><?= $filterQuery ? '没有匹配的关键词' : '关键词库为空' ?></div><p class="mt-1 text-[13px] text-slate-600">调整筛选条件，或在右侧添加关键词。</p></div>
        <?php else: ?>
            <div class="max-h-[620px] overflow-y-auto">
                <table class="data-table !min-w-[720px]">
                    <thead><tr><th>关键词</th><th>分类</th><th>语言</th><th>状态</th><th class="text-right">操作</th></tr></thead>
                    <tbody>
                    <?php foreach ($keywords as $k): ?>
                        <tr>
                            <td><span class="block max-w-[260px] truncate text-[14px] font-medium <?= (int) $k['is_active'] ? 'text-slate-200' : 'text-slate-500' ?>"><?= e($k['keyword']) ?></span><span class="mt-0.5 block font-mono text-[11px] uppercase tracking-wider text-slate-700"><?= e($k['notes'] ?: '无备注') ?></span></td>
                            <td><span class="flex items-center gap-1.5 whitespace-nowrap text-[13px] text-slate-400"><?= e(industry_name_display($k['industry_id'] ? (int) $k['industry_id'] : null, $k['industry_name'] ?? null)) ?></span></td>
                            <td><span class="tag font-mono"><?= e(language_name($k['language_code'])) ?></span></td>
                            <td><span class="status-badge <?= (int) $k['is_active'] ? 'border-signal/20 bg-signal/[0.05] text-signal' : 'border-white/10 bg-white/[0.03] text-slate-500' ?>"><span class="h-1.5 w-1.5 rounded-full <?= (int) $k['is_active'] ? 'bg-signal' : 'bg-slate-600' ?>"></span><?= (int) $k['is_active'] ? '已启用' : '已停用' ?></span></td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <a href="/jobs/create?keyword=<?= (int) $k['id'] ?>" class="grid h-7 w-7 place-items-center rounded-md text-slate-600 hover:bg-white/[0.05] hover:text-signal" title="用此词创建任务"><?= icon('crosshair', 'h-3.5 w-3.5') ?></a>
                                    <form method="post" action="/keywords/<?= (int) $k['id'] ?>/toggle"><?= csrf_field() ?><button class="grid h-7 w-7 place-items-center rounded-md text-slate-600 hover:bg-white/[0.05] hover:text-amber-300" title="切换状态"><?= icon('sync', 'h-3.5 w-3.5') ?></button></form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <div class="space-y-4 xl:col-span-4">
        <section class="panel reveal reveal-delay-2">
            <div class="panel-head"><div><div class="eyebrow mb-1">新增关键词</div><h2 class="panel-title"><?= icon('plus', 'h-4 w-4 text-signal') ?> 添加关键词</h2></div></div>
            <form method="post" action="/keywords" class="space-y-3 p-5">
                <?= csrf_field() ?>
                <div><label class="label">关键词 *</label><input name="keyword" class="input" placeholder="industrial machinery importers" maxlength="300" required><p class="field-hint">关键词只填采购意图，不写国家和城市；国家和城市在任务选点或批量任务里指定。</p></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">分类</label><select name="industry_id" class="select"><option value="">未分类</option><?php foreach ($industries as $i): ?><option value="<?= (int) $i['id'] ?>"><?= e(industry_name_display((int) $i['id'], $i['name'])) ?></option><?php endforeach; ?></select></div>
                    <div><label class="label">语言</label><select name="language_code" class="select"><?php foreach ($languageOptions as $code => $name): ?><option value="<?= e($code) ?>" <?= $code === 'en' ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">状态</label><label class="flex h-[42px] items-center gap-2 rounded-xl border border-white/[0.09] bg-ink-950/60 px-3 text-[13px] text-slate-400"><input type="checkbox" name="is_active" value="1" checked class="accent-[#20e3bd]"> 启用</label></div>
                    <div><label class="label">备注</label><input name="notes" class="input" placeholder="可选"></div>
                </div>
                <button class="btn btn-primary w-full"><?= icon('key', 'h-4 w-4') ?> 加入词库</button>
            </form>
        </section>

        <section class="panel reveal reveal-delay-3">
            <details>
                <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-4"><span><span class="eyebrow mb-1 block">批量导入</span><span class="panel-title text-[15px]"><?= icon('upload', 'h-4 w-4 text-plasma') ?> 批量导入</span></span><span class="font-mono text-[11px] text-slate-600">展开 +</span></summary>
                <form method="post" action="/keywords/bulk" class="space-y-3 border-t border-white/[0.06] p-5">
                    <?= csrf_field() ?>
                    <div class="grid grid-cols-2 gap-2">
                        <select name="industry_id" class="select"><option value="">未分类</option><?php foreach ($industries as $i): ?><option value="<?= (int) $i['id'] ?>"><?= e(industry_name_display((int) $i['id'], $i['name'])) ?></option><?php endforeach; ?></select>
                        <select name="language_code" class="select" aria-label="语言"><?php foreach ($languageOptions as $code => $name): ?><option value="<?= e($code) ?>" <?= $code === 'en' ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select>
                    </div>
                    <textarea name="keywords" class="textarea !min-h-[150px] font-mono !text-[14px]" placeholder="每行一个关键词&#10;emergency plumber London&#10;bathroom plumber London"></textarea>
                    <button class="btn btn-secondary w-full"><?= icon('upload', 'h-4 w-4') ?> 批量导入</button>
                    <p class="font-mono text-[10px] uppercase tracking-wider text-slate-700">按分类 / 语言 / 关键词自动去重</p>
                </form>
            </details>
        </section>
    </div>
</div>
