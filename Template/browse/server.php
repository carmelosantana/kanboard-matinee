<div class="page-header">
    <?= $this->matineeKit->breadcrumbs([
        ['label' => t('Media'), 'href' => ['MatineeBrowseController', 'index', 'plugin' => 'Matinee']],
        ['label' => $server['name']],
    ]) ?>
</div>

<?php if (empty($sections)): ?>
    <?= $this->matineeKit->empty(t('This server has no libraries to browse.'), '') ?>
<?php else: ?>
    <ul>
        <?php foreach ($sections as $section): ?>
        <li><a href="<?= $this->url->href('MatineeBrowseController', 'listing', ['plugin' => 'Matinee', 'ref' => $section['ref']]) ?>"><?= $this->text->e($section['title']) ?></a></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
