<div class="page-header">
    <h2><?= $this->url->link(t('Media'), 'MatineeBrowseController', 'index', ['plugin' => 'Matinee']) ?></h2>
</div>

<?= $this->matineeKit->callout(t('Could not reach that server.'), '', 'error') ?>
