<section data-slot="settings-section" data-own-actions>
    <header><h3><?= t('Plex servers') ?></h3></header>
    <div data-part="body">
        <?php if (empty($servers)): ?>
            <p class="form-help"><?= t('No Plex server is connected.') ?></p>
        <?php else: ?>
            <div data-slot="record-list">
                <?php foreach ($servers as $server): ?>
                    <div data-part="record">
                        <div data-part="title">
                            <?= $this->url->link($this->text->e($server['name']), 'MatineeServerController', 'show', ['plugin' => 'Matinee', 'server_id' => $server['id']]) ?>
                        </div>
                        <div data-part="meta">
                            <span><?= t('Owner: %s', $server['owner']) ?></span>
                            <span><?= t('Host: %s', $server['host']) ?></span>
                            <span><?= t('Status: %s', $server['status']) ?></span>
                            <span><?= t('Shared: %s', $server['is_shared'] ? t('Yes') : t('No')) ?></span>
                        </div>
                        <div data-part="actions">
                            <form method="post" action="<?= $this->url->href('MatineeAdminController', 'toggle', ['plugin' => 'Matinee', 'server_id' => $server['id']]) ?>" class="form-inline" data-kind="toggle">
                                <?= $this->form->csrf() ?>
                                <input type="hidden" name="enabled" value="<?= $server['is_enabled'] ? '0' : '1' ?>">
                                <button type="submit" class="btn"><?= $server['is_enabled'] ? t('Disable') : t('Enable') ?></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach ?>
            </div>
        <?php endif ?>
    </div>
</section>
