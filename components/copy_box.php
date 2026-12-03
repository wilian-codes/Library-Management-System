<?php
// One copy's Details box on the book page. Needs $copy (a row of book_copies()) and $history (book_loan_history()).
// The buttons depend on its status.
// Variables of this file start with $copyBox, because it shares them with the page.
$copyBox = "copy_{$copy['copy_id']}";
$copyBoxWithdrawn = $copy['deleted_at'] !== null;
$copyBoxMissed = $copy['status'] === 'MISSING' ? checks_missed($copy['copy_id']) : 0;

/** A form posting one action about this copy. */
$copyBoxForm = function (string $action, string $confirm = '', bool $isDanger = false) use ($copy): void {
    ?>
    <form class="form" method="post" data-api="<?= e(url('api/copies.php')) ?>"<?= $confirm === '' ? '' : ' data-confirm="' . e($confirm) . '"' ?><?= $isDanger ? ' data-confirm-danger' : '' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="id" value="<?= e($copy['copy_id']) ?>">
    <?php
};
?>
<dialog class="sheet wide" id="<?= e($copyBox) ?>" aria-labelledby="<?= e($copyBox) ?>_title">
    <div class="member-head">
        <div>
            <p class="eyebrow">Copy</p>
            <h2 id="<?= e($copyBox) ?>_title"><?= e($copy['call_no']) ?></h2>
        </div>
        <span class="badge <?= $copyBoxWithdrawn ? '' : ($copy['status'] === 'AVAILABLE' ? 'ok' : (in_array($copy['status'], ['MISSING', 'LOST'], true) ? 'bad' : 'wait')) ?>"><?= $copyBoxWithdrawn ? 'Withdrawn' : e(label_of($copy['status'])) ?></span>
    </div>

    <dl class="sheet-details">
        <dt>Barcode</dt><dd><?= e($copy['accession_no']) ?></dd>
        <?php if ($copyBoxWithdrawn): ?>
            <dt>Withdrawn</dt><dd><?= e(format_date($copy['deleted_at'])) ?></dd>
            <dt>Reason</dt><dd><?= e($copy['withdraw_reason']) ?></dd>
        <?php else: ?>
            <dt>Shelf</dt><dd><?= e($copy['shelf']) ?></dd>
            <dt>Place</dt><dd><?= e(label_of($copy['place'])) ?></dd>
            <dt>Condition</dt><dd><?= e(label_of($copy['condition'])) ?></dd>
        <?php endif; ?>
    </dl>

    <?php $copyBoxHistory = array_values(array_filter($history, fn(array $copyBoxLoan): bool => (int) $copyBoxLoan['copy_id'] === (int) $copy['copy_id'])); ?>
    <details class="copy-history">
        <summary><h3>History</h3><span class="count-pill"><?= e(count($copyBoxHistory)) ?></span><span class="muted-small">who borrowed this copy, and any penalties</span></summary>
        <?php loan_history_table($copyBoxHistory, 'copy'); ?>
    </details>

    <?php if ($copyBoxWithdrawn): ?>
        <p class="muted">For a copy that turned up, or was withdrawn by mistake. It gets a new call number and label.</p>
        <?php $copyBoxForm('restore', 'Restore this copy? It gets a new call number and label.'); ?>
            <div class="sheet-actions">
                <button class="plain" type="button" command="close" commandfor="<?= e($copyBox) ?>" data-close>Close</button>
                <button type="submit">Restore</button>
            </div>
        </form>
    <?php else: ?>
        <?php if (in_array($copy['status'], ['MISSING', 'LOST'], true)): ?>
            <?php $copyBoxForm('found', 'Is this copy in your hands?'); ?>
                <h3>Found</h3>
                <p class="muted">If a member still had to replace it, that is settled. Late penalties stay.</p>
                <button class="plain" type="submit">Found, put on the Just returned shelf</button>
            </form>
        <?php endif; ?>
        <?php if ($copy['status'] === 'MISSING' && $copyBoxMissed >= setting_int('missing_check_limit')): ?>
            <?php $copyBoxForm('lost', 'Mark this copy lost?', true); ?>
                <h3>Mark lost early</h3>
                <p class="muted">It stayed missing through <?= e($copyBoxMissed) ?> shelf checks.</p>
                <?php field('lost_reason', 'Reason', max: 300, id: "{$copyBox}_lost_reason"); ?>
                <button class="danger" type="submit">Mark lost</button>
            </form>
        <?php endif; ?>
        <?php if ($copy['status'] === 'REPAIR'): ?>
            <?php $copyBoxForm('repaired'); ?>
                <h3>Repair</h3>
                <button class="plain" type="submit">Repaired, put on the Just returned shelf</button>
            </form>
        <?php endif; ?>

        <?php $copyBoxForm('update'); ?>
            <h3>Change</h3>
            <?php
            select_field('condition', 'Condition', options_of(COPY_CONDITIONS), $copy['condition'], "{$copyBox}_condition");
            field('listed_price', 'Listed price in pesos (optional)', $copy['listed_price'] === null ? '' : number_format((float) $copy['listed_price'], 2, '.', ''), max: 9, required: false, id: "{$copyBox}_price");
            field('acquired_at', 'Date acquired (optional)', (string) $copy['acquired_at'], type: 'date', required: false, id: "{$copyBox}_acquired");
            ?>
            <div class="sheet-actions">
                <button class="plain" type="button" command="close" commandfor="<?= e($copyBox) ?>" data-close>Close</button>
                <button type="submit"><?= icon('check') ?>Save</button>
            </div>
        </form>

        <?php $copyBoxForm('withdraw', 'Withdraw this copy? Its call number becomes free.', true); ?>
            <h3>Withdraw</h3>
            <p class="muted">For a copy that is lost, beyond repair, or no longer wanted. Only while it is available, lost or on the repair shelf.</p>
            <?php field('reason', 'Reason', max: 300, id: "{$copyBox}_reason"); ?>
            <button class="danger" type="submit">Withdraw</button>
        </form>
    <?php endif; ?>
</dialog>
