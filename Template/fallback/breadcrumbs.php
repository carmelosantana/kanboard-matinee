<nav data-slot="breadcrumbs" aria-label="<?= $this->text->e(t('Breadcrumb')) ?>">
    <ol class="matinee-crumbs">
        <?php foreach ($items as $index => $item): ?>
            <li>
                <?php if ($index === $last): ?>
                    <span aria-current="page"><?= $this->text->e($item['label']) ?></span>
                <?php elseif ($item['href'] !== null): ?>
                    <a href="<?= $this->text->e($item['href']) ?>"><?= $this->text->e($item['label']) ?></a>
                <?php else: ?>
                    <span><?= $this->text->e($item['label']) ?></span>
                <?php endif ?>
            </li>
        <?php endforeach ?>
    </ol>
</nav>
