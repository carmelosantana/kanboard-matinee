<?php $library = $page['sectionTitle'] === '' ? t('Library') : $page['sectionTitle'] ?>
<div class="page-header">
    <?= $this->matineeKit->breadcrumbs([
        ['label' => t('Media'), 'href' => ['MatineeBrowseController', 'index', 'plugin' => 'Matinee']],
        ['label' => $page['server']['name'], 'href' => ['MatineeBrowseController', 'server', 'plugin' => 'Matinee', 'server_id' => $page['server']['id']]],
        ['label' => $library],
    ]) ?>
</div>

<?php if ($pastEnd): ?>
    <?= $this->matineeKit->empty(t('Nothing to show here.'), '', fn (): string => '<a href="'.$this->url->href('MatineeBrowseController', 'listing', ['plugin' => 'Matinee', 'ref' => $ref, 'start' => 0]).'">'.t('Back to the first page').'</a>') ?>
<?php elseif (empty($page['items'])): ?>
    <?= $this->matineeKit->empty(t('Nothing to show here.'), '') ?>
<?php else: ?>
    <ul data-slot="media-grid" data-layout="grid" aria-label="<?= $this->text->e($library) ?>">
        <?php foreach ($page['items'] as $item): ?>
        <li data-slot="media-card" data-ratio="square">
            <?php if ($item['browseRef'] !== null): ?>
            <a data-slot="media-card-link" href="<?= $this->url->href('MatineeBrowseController', 'listing', ['plugin' => 'Matinee', 'ref' => $item['browseRef']]) ?>">
            <?php endif ?>
                <span data-slot="media-card-art"><?php if ($item['artRef'] !== null): ?><img src="<?= $this->url->href('MatineeBrowseController', 'art', ['plugin' => 'Matinee', 'ref' => $item['artRef'], 'size' => 144]) ?>" alt="" loading="lazy" decoding="async" width="144" height="144"><?php endif ?></span>
                <span data-slot="media-card-title"><?= $this->text->e($item['title']) ?></span>
            <?php if ($item['browseRef'] !== null): ?>
            </a>
            <?php endif ?>
            <?php if ($item['subtitle'] !== ''): ?>
            <span data-slot="media-card-meta"><?= $this->text->e($item['subtitle']) ?></span>
            <?php endif ?>
            <?php if ($item['year'] !== null): ?>
            <span data-slot="media-card-meta"><?= $this->text->e((string) $item['year']) ?></span>
            <?php endif ?>
            <?php if ($item['playRef'] !== null): ?>
            <a data-slot="media-card-action" href="<?= $this->url->href('MatineePlayController', 'play', ['plugin' => 'Matinee', 'ref' => $item['playRef']]) ?>"><?= t('Play') ?></a>
            <?php endif ?>
        </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

<?php if (! $pastEnd && $page['total'] > 0): ?>
<nav data-slot="pager" aria-label="<?= $this->text->e(t('Pagination')) ?>">
    <span><?= t('%d–%d of %d', $page['start'] + 1, min($page['start'] + $page['pageSize'], $page['total']), $page['total']) ?></span>
    <?php if ($prev !== null || $next !== null): ?>
    <div>
        <?php if ($prev !== null): ?>
        <a href="<?= $this->url->href('MatineeBrowseController', 'listing', ['plugin' => 'Matinee', 'ref' => $ref, 'start' => $prev]) ?>" rel="prev"><?= t('Previous') ?></a>
        <?php endif ?>
        <?php if ($next !== null): ?>
        <a href="<?= $this->url->href('MatineeBrowseController', 'listing', ['plugin' => 'Matinee', 'ref' => $ref, 'start' => $next]) ?>" rel="next"><?= t('Next') ?></a>
        <?php endif ?>
    </div>
    <?php endif ?>
</nav>
<?php endif ?>
