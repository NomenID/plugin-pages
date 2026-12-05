<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

use Nomen\Src\Time;

/** @var array $items @var string $base @var string $csrf @var string $notice */
?>
<?php if ($notice !== ''): ?>
    <div class="a-alert a-alert--success"><?= htmlspecialchars($notice) ?></div>
<?php endif; ?>

<p class="a-hint" style="margin:0 0 14px">
    <?= t('Changes submitted by editors wait here until an administrator approves or rejects them.') ?>
</p>

<?php if ($items === []): ?>
    <div class="a-empty"><?= t('Nothing pending') ?></div>
<?php else: ?>
    <div class="a-table-wrap">
        <table class="a-table">
            <thead>
                <tr><th><?= t('Page') ?></th><th><?= t('Submitted by') ?></th><th><?= t('Time') ?></th><th><?= t('Note') ?></th><th class="a-td-actions"><?= t('Actions') ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($items as $revision): ?>
                    <?php $url = $base . '/' . $revision['slug'] . '/history/' . (int)$revision['id']; ?>
                    <tr>
                        <td>
                            <a class="a-link a-link--strong" href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars((string)$revision['title']) ?></a>
                            <div class="a-sub a-mono"><?= htmlspecialchars((string)$revision['slug']) ?></div>
                        </td>
                        <td><?= htmlspecialchars((string)($revision['editor_name'] ?: t('System'))) ?></td>
                        <td class="a-nowrap"><?= htmlspecialchars(Time::display((string)$revision['created_at'], 'Y-m-d H:i')) ?></td>
                        <td><?= htmlspecialchars((string)$revision['note']) ?></td>
                        <td class="a-td-actions">
                            <a class="a-btn a-btn--ghost a-btn--sm" href="<?= htmlspecialchars($url) ?>"><?= t('Compare') ?></a>
                            <form method="post" action="<?= htmlspecialchars($base . '/-/review/' . (int)$revision['id']) ?>" style="display:inline">
                                <?= $csrf ?>
                                <input type="hidden" name="decision" value="approve">
                                <button class="a-btn a-btn--primary a-btn--sm" type="submit"><?= t('Approve') ?></button>
                            </form>
                            <form method="post" action="<?= htmlspecialchars($base . '/-/review/' . (int)$revision['id']) ?>" style="display:inline">
                                <?= $csrf ?>
                                <input type="hidden" name="decision" value="reject">
                                <button class="a-btn a-btn--ghost a-btn--sm" type="submit"><?= t('Reject') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
