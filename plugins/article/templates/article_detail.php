<?php
/**
 * 文章详情页模板
 */
Theme::partial('header');
?>

<div class="page-hero-header">
    <div class="container">
        <div class="page-hero-left">
            <div class="page-hero-icon">
                <i class="ti ti-article"></i>
            </div>
            <div class="page-hero-info">
                <h1><?= Theme::e($article['title']) ?></h1>
                <p class="page-hero-desc">
                    <?php if (!empty($article['author'])): ?>作者：<?= Theme::e($article['author']) ?> · <?php endif; ?>
                    <?= formatDate($article['created_at']) ?> · <?= (int)$article['views'] ?> 阅读
                </p>
            </div>
        </div>
    </div>
</div>

<div class="container">
    <div class="breadcrumb-bar">
        <nav class="breadcrumb">
            <a href="/">首页</a>
            <span class="separator">/</span>
            <a href="<?= Theme::eAttr(Rewrite::url('article_list')) ?>">文章专栏</a>
            <span class="separator">/</span>
            <span class="current"><?= Theme::e(mb_substr($article['title'], 0, 20)) ?></span>
        </nav>
    </div>

    <article class="article-detail">
        <!-- 文章头部信息 -->
        <div class="article-detail-header">
            <h1 class="article-detail-title"><?= Theme::e($article['title']) ?></h1>

            <div class="article-detail-meta">
                <?php if (!empty($article['author'])): ?>
                <span><i class="ti ti-user"></i> <?= Theme::e($article['author']) ?></span>
                <?php endif; ?>
                <?php if (!empty($article['category'])): ?><span class="category-tag"><i class="ti ti-folder"></i> <?= Security::e($article['category']) ?></span><?php endif; ?>
                <?php if (!empty($article['tags'])): ?>
                <span><i class="ti ti-tags"></i>
                    <?php foreach (array_slice(explode(',', $article['tags']), 0, 3) as $tag): ?>
                        <span class="tag-mini"><?= Theme::e(trim($tag)) ?></span>
                    <?php endforeach; ?>
                </span>
                <?php endif; ?>
            </div>
        </div>

        <!-- 摘要 -->
        <?php if (!empty($article['excerpt'])): ?>
        <div class="article-excerpt-box">
            <i class="ti ti-quote"></i>
            <p><?= Theme::e($article['excerpt']) ?></p>
        </div>
        <?php endif; ?>

        <!-- 正文内容 -->
        <div class="article-content">
            <?php
            $articleContent = Security::cleanHtml($article['content'] ?? '');
            // 图片自动ALT插件启用时：服务端为缺失/空 alt 的正文图片补齐文章标题（利于SEO，不依赖JS执行）
            if (function_exists('auto_alt_fill_images')) {
                $articleContent = auto_alt_fill_images($articleContent, $article['title'] ?? '');
            }
            ?>
            <?= $articleContent ?>
        </div>

        <!-- 底部操作 -->
        <div class="article-detail-footer">
            <a href="<?= Theme::eAttr(Rewrite::url('article_list')) ?>" class="btn-back">
                <i class="ti ti-arrow-left"></i> 返回文章列表
            </a>
            <div class="article-share">
                <span>分享：</span>
                <a href="javascript:void(0)" id="btnShareSite" data-share-title="<?= Theme::eAttr($article['title'] ?? '') ?>" title="复制标题和链接"><i class="ti ti-link"></i></a>
            </div>
        </div>
    </article>
</div>

<?php Theme::partial('footer'); ?>
