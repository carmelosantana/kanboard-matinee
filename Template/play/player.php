<div class="page-header">
    <?= $this->matineeKit->breadcrumbs([
        ['label' => t('Media'), 'href' => ['MatineeBrowseController', 'index', 'plugin' => 'Matinee']],
        ['label' => $page['server']['name'], 'href' => ['MatineeBrowseController', 'server', 'plugin' => 'Matinee', 'server_id' => $page['server']['id']]],
        ['label' => $page['title']],
    ]) ?>
</div>

<?= $this->matineeKit->stage($this->render('Matinee:play/stage_content', ['page' => $page, 'csrf' => $csrf])) ?>
