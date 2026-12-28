<?php defined('BASEPATH') or exit('No direct script access allowed');
/*
 * Search box and filters on the Fund Request and Imprest lists.
 * Needs: $search_action (page url), $search (current values), $search_statuses [value => label],
 * $requesters, $can_view_all, $keep (hidden fields that keep the active tab), $found (number of rows).
 * The text box is called "find", not "q": Perfex reads ?q= on every admin page as its own top search.
 */
?>
<style>
.fr-search { background: #fafbfc; border: 1px solid #e6e9ed; border-radius: 6px; padding: 12px 14px; margin-bottom: 14px; }
.fr-search .fr-q { display: flex; }
.fr-search .fr-q input { flex: 1; height: 38px; border-radius: 4px 0 0 4px; }
.fr-search .fr-q button { height: 38px; width: 46px; border: 1px solid #2c3e50; background: #2c3e50; color: #fff; border-radius: 0 4px 4px 0; cursor: pointer; }
.fr-search .fr-q button:hover { background: #1f2d3a; }
.fr-search label { font-size: 11px; color: #8a94a0; margin: 8px 0 2px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }
.fr-search .fr-actions { margin-top: 12px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
</style>
<form method="get" action="<?php echo $search_action; ?>" class="fr-search">
    <?php foreach ($keep as $k => $v) { ?><input type="hidden" name="<?php echo $k; ?>" value="<?php echo html_escape($v); ?>"><?php } ?>
    <div class="fr-q">
        <input type="text" name="find" class="form-control" value="<?php echo html_escape($search['find']); ?>" maxlength="100" placeholder="<?php echo html_escape($search_placeholder); ?>" autocomplete="off">
        <button type="submit" title="<?php echo _l('fund_request_search_button'); ?>"><i class="fa fa-search"></i></button>
    </div>
    <div class="row">
        <div class="col-md-2 col-sm-6">
            <label><?php echo _l('fund_request_status'); ?></label>
            <select name="status" class="form-control input-sm">
                <option value=""><?php echo _l('fund_request_search_any'); ?></option>
                <?php foreach ($search_statuses as $k => $label) { ?>
                <option value="<?php echo $k; ?>" <?php echo $search['status'] === $k ? 'selected' : ''; ?>><?php echo html_escape($label); ?></option>
                <?php } ?>
            </select>
        </div>
        <?php if ($can_view_all) { ?>
        <div class="col-md-2 col-sm-6">
            <label><?php echo _l('fund_request_requested_by'); ?></label>
            <select name="requested_by" class="form-control input-sm">
                <option value=""><?php echo _l('fund_request_search_anyone'); ?></option>
                <?php foreach ($requesters as $rq) { ?>
                <option value="<?php echo (int) $rq->staffid; ?>" <?php echo (int) $search['requested_by'] === (int) $rq->staffid ? 'selected' : ''; ?>><?php echo html_escape(trim($rq->firstname . ' ' . $rq->lastname)); ?></option>
                <?php } ?>
            </select>
        </div>
        <?php } ?>
        <div class="col-md-2 col-sm-6">
            <label><?php echo _l('fund_request_search_from'); ?></label>
            <input type="date" name="date_from" class="form-control input-sm" value="<?php echo html_escape($search['date_from']); ?>">
        </div>
        <div class="col-md-2 col-sm-6">
            <label><?php echo _l('fund_request_search_to'); ?></label>
            <input type="date" name="date_to" class="form-control input-sm" value="<?php echo html_escape($search['date_to']); ?>">
        </div>
        <div class="col-md-2 col-sm-6">
            <label><?php echo _l('fund_request_search_min'); ?></label>
            <input type="text" name="min_amount" class="form-control input-sm" inputmode="decimal" value="<?php echo html_escape($search['min_amount']); ?>">
        </div>
        <div class="col-md-2 col-sm-6">
            <label><?php echo _l('fund_request_search_max'); ?></label>
            <input type="text" name="max_amount" class="form-control input-sm" inputmode="decimal" value="<?php echo html_escape($search['max_amount']); ?>">
        </div>
    </div>
    <div class="fr-actions">
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-search"></i> <?php echo _l('fund_request_search_button'); ?></button>
        <?php if ($is_searching) { ?>
        <a href="<?php echo $search_action . ($keep ? '?' . http_build_query($keep) : ''); ?>" class="btn btn-default btn-sm"><?php echo _l('fund_request_search_clear'); ?></a>
        <?php } ?>
        <span class="text-muted"><?php echo _l('fund_request_search_count', $found); ?></span>
    </div>
</form>
