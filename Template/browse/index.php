<div class="page-header">
    <h2><?= t('Media') ?></h2>
</div>

<?php if (empty($servers)): ?>
    <?= $this->matineeKit->empty(t('No Plex server is shared with you yet.'), '') ?>
<?php else: ?>
    <ul>
        <?php foreach ($servers as $server): ?>
        <li><?= $this->url->link($this->text->e($server['name']), 'MatineeBrowseController', 'server', ['plugin' => 'Matinee', 'server_id' => $server['id']]) ?></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
