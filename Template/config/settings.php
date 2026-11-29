<div class="page-header">
    <h2><?= t('Resend') ?></h2>
</div>

<div data-slot="settings-page" data-layout="split">
    <div data-slot="settings-intro">
        <p><?= t('Resend only sends from a domain you have verified in your Resend account.') ?></p>
        <div data-part="pills">
            <?php if ($is_active): ?>
                <span data-slot="pill" data-tone="success"><?= t('Resend is the active email transport.') ?></span>
            <?php else: ?>
                <span data-slot="pill" data-tone="warning"><?= t('Resend is not the active email transport.') ?></span>
            <?php endif ?>
        </div>
        <?php if (!$is_active && $mail_config_ui): ?>
            <p><?= $this->url->link(t('Select "resend" in Email settings'), 'ConfigController', 'email') ?></p>
        <?php elseif (!$is_active): ?>
            <p><?= t('Email settings are locked by the administrator. Set MAIL_TRANSPORT=resend in config.php or the environment.') ?></p>
        <?php endif ?>
    </div>

    <form method="post" action="<?= $this->url->href('ResendSettingsController', 'save', ['plugin' => 'Resend']) ?>" autocomplete="off" data-settings-form>
        <?= $this->form->csrf() ?>

        <section data-slot="settings-section" id="resend-key">
            <header><h3><?= t('API key') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-kind="secret" data-width="lg">
                    <?= $this->form->label(t('API key'), 'api_key') ?>
                    <p class="form-help" data-part="desc" id="resend-key-desc">
                        <?= t('Leave blank to keep the current key. Without a stored key, Resend uses RESEND_API_KEY.') ?>
                        <?php if ($key_source === 'stored'): ?>
                            <?= t('Use Remove and save to clear the stored key.') ?>
                        <?php endif ?>
                    </p>
                    <div data-part="control">
                        <div data-slot="secret" data-state="<?= $key_source === 'none' ? 'empty' : $key_source ?>">
                            <div data-part="current">
                                <?php if ($key_source === 'stored'): ?>
                                    <span data-part="source"><?= t('Stored') ?></span>
                                <?php elseif ($key_source === 'env'): ?>
                                    <span data-part="source"><?= t('From environment') ?></span>
                                <?php else: ?>
                                    <p class="alert alert-error"><?= t('No API key is configured. Email sent through Resend will be dropped.') ?></p>
                                <?php endif ?>
                                <?php if ($masked_key !== ''): ?>
                                    <code><?= $this->text->e($masked_key) ?></code>
                                <?php endif ?>
                                <?php if ($has_settings_kit && $key_source === 'stored'): ?>
                                    <button type="button" class="btn" data-action="replace"><?= t('Replace') ?></button>
                                    <button type="button" class="btn" data-action="remove"><?= t('Remove') ?></button>
                                <?php endif ?>
                            </div>
                            <div data-part="entry"<?= $has_settings_kit && $key_source === 'stored' ? ' data-collapsed' : '' ?>>
                                <?= $this->form->password('api_key', ['api_key' => ''], [], [
                                    'autocomplete="new-password"',
                                    'placeholder="re_…"',
                                    'aria-describedby="resend-key-desc"',
                                ], 'form-text') ?>
                                <?php if ($has_settings_kit): ?>
                                    <button type="button" class="btn" data-action="reveal" aria-controls="form-api_key" aria-pressed="false"><?= t('Show') ?></button>
                                <?php endif ?>
                            </div>
                            <?php if ($key_source === 'stored'): ?>
                                <?php if ($has_settings_kit): ?>
                                    <?= $this->form->hidden('api_key_remove', ['api_key_remove' => '0']) ?>
                                <?php else: ?>
                                    <?= $this->form->checkbox('api_key_remove', t('Remove'), 1, false, '', ['aria-describedby' => 'resend-key-desc']) ?>
                                <?php endif ?>
                            <?php endif ?>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section data-slot="settings-section" id="resend-sender">
            <header><h3><?= t('Sender') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-width="md">
                    <?= $this->form->label(t('From address'), 'from_address') ?>
                    <p class="form-help" data-part="desc" id="resend-address-desc"><?= t('Use an address on a verified domain. Leave blank to use the sender address from Email settings.') ?></p>
                    <div data-part="control">
                        <?php
                        $addressAttributes = [
                            'placeholder="' . $this->text->e($this->app->config('mail_sender_address') ?: MAIL_FROM) . '"',
                        ];
                        if ($address_error !== '') {
                            $addressAttributes[] = 'aria-invalid="true"';
                            $addressAttributes[] = 'aria-describedby="resend-address-desc resend-address-error"';
                        } else {
                            $addressAttributes[] = 'aria-describedby="resend-address-desc"';
                        }
                        ?>
                        <?= $this->form->email('from_address', ['from_address' => $from_address], [], $addressAttributes) ?>
                        <p data-part="error" id="resend-address-error"<?= $address_error === '' ? ' hidden' : '' ?>><?= $address_error ?></p>
                    </div>
                </div>
                <div data-slot="setting" data-width="md">
                    <?= $this->form->label(t('From name'), 'from_name') ?>
                    <p class="form-help" data-part="desc" id="resend-name-desc"><?= t('Optional. Blank keeps Kanboard\'s per-email name, e.g. "Alice via Kanboard".') ?></p>
                    <div data-part="control">
                        <?= $this->form->text('from_name', ['from_name' => $from_name], [], [
                            'placeholder="' . t('%s via Kanboard', t('User')) . '"',
                            'aria-describedby="resend-name-desc"',
                        ]) ?>
                    </div>
                </div>
            </div>
        </section>

        <div class="form-actions" data-slot="save-bar">
            <span data-part="state" role="status"><?= $address_error === '' ? t('All changes saved') : t('1 field needs fixing') ?></span>
            <?php if ($has_settings_kit): ?>
                <button type="button" class="btn" data-action="discard"><?= t('Discard') ?></button>
            <?php endif ?>
            <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
        </div>
    </form>
</div>
