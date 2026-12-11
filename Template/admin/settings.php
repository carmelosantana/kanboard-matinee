<div class="page-header">
    <h2>Matinee</h2>
</div>

<div data-slot="settings-page" data-layout="split">
    <div data-slot="settings-intro">
        <dl data-slot="fact-list">
            <dt><?= t('Encryption key ID') ?></dt>
            <?php if ($key === null): ?>
                <dd><p class="alert alert-error"><?= t('The Matinee key could not be loaded. Check MATINEE_KEY or the key file.') ?></p></dd>
                <dd></dd>
            <?php else: ?>
                <dd><code><?= $this->text->e($key['id']) ?></code></dd>
                <dd><span data-part="source"><?= $key['source'] === 'env' ? t('the MATINEE_KEY environment variable') : t('the key file in the data directory') ?></span></dd>
            <?php endif ?>
        </dl>
    </div>

    <?php
    $limitMax = \Kanboard\Plugin\Matinee\Model\Settings::LIMIT_MAX;
    $limitAttributes = ['min="1"', 'max="'.$limitMax.'"', 'required="required"'];
    $limitHelp = t('Enter a whole number from 1 to %d.', $limitMax);
    ?>
    <form method="post" action="<?= $this->url->href('MatineeAdminController', 'save', ['plugin' => 'Matinee']) ?>" autocomplete="off" data-settings-form>
        <?= $this->form->csrf() ?>

        <section data-slot="settings-section">
            <header><h3><?= t('Connecting') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-width="md">
                    <?= $this->form->label(t('Who may connect a Plex server'), 'matinee_connect_policy') ?>
                    <p class="form-help" data-part="desc" id="matinee_connect_policy-desc"><?= t('Choose whether any active user can add a Plex server or only administrators can.') ?></p>
                    <div data-part="control">
                        <?= $this->form->select('matinee_connect_policy', $policies, $values, [], ['aria-describedby="matinee_connect_policy-desc"']) ?>
                    </div>
                </div>
                <div data-slot="setting" data-width="xs">
                    <?= $this->form->label(t('Server connection attempts per user'), 'matinee_attempt_limit') ?>
                    <p class="form-help" data-part="desc" id="matinee_attempt_limit-desc"><?= t('Further connection attempts are blocked until the limit resets.') ?> <?= $limitHelp ?></p>
                    <div data-part="control">
                        <span data-part="with-unit">
                            <?= $this->form->number('matinee_attempt_limit', $values, [], [...$limitAttributes, 'aria-describedby="matinee_attempt_limit-desc"']) ?>
                            <?= t('per 10 minutes') ?>
                        </span>
                        <p data-part="error" hidden></p>
                    </div>
                </div>
                <div data-slot="setting" data-width="xs">
                    <?= $this->form->label(t('Servers per user'), 'matinee_max_servers') ?>
                    <p class="form-help" data-part="desc" id="matinee_max_servers-desc"><?= t('Limits how many Plex servers each user can keep connected.') ?> <?= $limitHelp ?></p>
                    <div data-part="control">
                        <?= $this->form->number('matinee_max_servers', $values, [], [...$limitAttributes, 'aria-describedby="matinee_max_servers-desc"']) ?>
                        <p data-part="error" hidden></p>
                    </div>
                </div>
            </div>
        </section>

        <section data-slot="settings-section">
            <header><h3><?= t('Streams') ?></h3></header>
            <div data-part="body">
                <?php foreach ([
                    'matinee_stream_cap_server' => [t('Long streams per server'), t('Maximum simultaneous video and transcoded music streams from each Plex server.')],
                    'matinee_stream_cap_user' => [t('Long streams per user'), t('Maximum simultaneous video and transcoded music streams each user can play.')],
                    'matinee_stream_cap_global' => [t('Long streams on this Kanboard'), t('Video sessions and transcoded music count. Keep the last limit under a quarter of PHP-FPM\'s pm.max_children.')],
                    'matinee_inflight_global' => [t('Plex requests in flight on this Kanboard'), t('Playlists, video segments, music, posters and listings Plex is answering at once, at most 4 per user. Keep it under half of PHP-FPM\'s pm.max_children.')],
                ] as $field => [$label, $description]): ?>
                    <div data-slot="setting" data-width="xs">
                        <?= $this->form->label($label, $field) ?>
                        <p class="form-help" data-part="desc" id="<?= $field ?>-desc"><?= $description ?> <?= $limitHelp ?></p>
                        <div data-part="control">
                            <?= $this->form->number($field, $values, [], [...$limitAttributes, 'aria-describedby="'.$field.'-desc"']) ?>
                            <p data-part="error" hidden></p>
                        </div>
                    </div>
                <?php endforeach ?>
            </div>
        </section>

        <section data-slot="settings-section">
            <header><h3><?= t('Network') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-kind="list" data-width="full">
                    <?= $this->form->label(t('Private targets'), 'matinee_private_targets') ?>
                    <p class="form-help" data-part="desc" id="matinee_private_targets-desc"><?= t('One per line: a host, IP address or CIDR range, with an optional :port. A private address is reachable only when it matches an entry. Loopback needs an IP or CIDR entry.') ?></p>
                    <div data-part="control">
                        <div data-slot="list-editor">
                            <?= $this->form->textarea('matinee_private_targets', $values, [], ['rows="4"', 'spellcheck="false"', 'aria-describedby="matinee_private_targets-desc"']) ?>
                        </div>
                    </div>
                </div>
                <div data-slot="setting" data-kind="list" data-width="full">
                    <?= $this->form->label(t('Allowed hosts'), 'matinee_allowed_hosts') ?>
                    <p class="form-help" data-part="desc" id="matinee_allowed_hosts-desc"><?= t('One per line: a host name, IP address or *.domain. Leave empty to allow any public host.') ?></p>
                    <div data-part="control">
                        <div data-slot="list-editor">
                            <?= $this->form->textarea('matinee_allowed_hosts', $values, [], ['rows="4"', 'spellcheck="false"', 'aria-describedby="matinee_allowed_hosts-desc"']) ?>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="form-actions" data-slot="save-bar">
            <span data-part="state" role="status"><?= t('All changes saved') ?></span>
            <button type="reset" class="btn" data-action="discard"><?= t('Discard') ?></button>
            <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
        </div>
    </form>

    <?= $this->render('Matinee:admin/servers', ['servers' => $servers]) ?>
</div>
