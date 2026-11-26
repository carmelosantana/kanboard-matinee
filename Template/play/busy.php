<div class="page-header">
    <h2><?= $this->url->link(t('Media'), 'MatineeBrowseController', 'index', ['plugin' => 'Matinee']) ?></h2>
</div>

<?= $this->matineeKit->callout(t('This server is busy right now. Try again in a minute.'), '', 'warning') ?>
