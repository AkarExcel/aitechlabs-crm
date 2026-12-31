<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <h4 class="tw-mt-0"><?php echo _l('muse_connector'); ?></h4>
        <p><?php echo _l('muse_base_url'); ?>: <code><?php echo html_escape($api_base); ?></code></p>

        <?php if ($new_token !== null) { ?>
        <div class="alert alert-warning">
            <p><strong><?php echo _l('muse_new_token'); ?></strong></p>
            <div class="input-group">
                <input type="text" class="form-control" id="muse-new-token" readonly value="<?php echo html_escape($new_token); ?>">
                <span class="input-group-btn"><button type="button" class="btn btn-default" onclick="var f=document.getElementById('muse-new-token');f.select();document.execCommand('copy');"><?php echo _l('muse_copy'); ?></button></span>
            </div>
        </div>
        <?php } ?>

        <div class="panel_s"><div class="panel-body">
            <h4 class="tw-mt-0"><?php echo _l('muse_tokens'); ?></h4>
            <?php if (!$tokens) { ?><p class="text-muted"><?php echo _l('muse_no_tokens'); ?></p><?php } else { ?>
            <div class="table-responsive"><table class="table">
                <thead><tr><th><?php echo _l('muse_token_name'); ?></th><th><?php echo _l('muse_scopes'); ?></th><th><?php echo _l('muse_issued'); ?></th><th><?php echo _l('muse_issued_by'); ?></th><th><?php echo _l('muse_last_used'); ?></th><th><?php echo _l('muse_status'); ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($tokens as $t) { ?>
                    <tr>
                        <td><?php echo html_escape($t->name); ?></td>
                        <td><?php foreach (array_filter(explode(',', $t->scopes)) as $s) { ?><span class="label label-default"><?php echo html_escape($s); ?></span> <?php } ?></td>
                        <td><?php echo _dt($t->created_at); ?></td>
                        <td><?php echo html_escape(get_staff_full_name($t->staff_id)); ?></td>
                        <td><?php echo $t->last_used_at ? _dt($t->last_used_at) : _l('muse_never'); ?></td>
                        <td><?php echo $t->revoked_at ? '<span class="label label-danger">' . _l('muse_revoked') . '</span>' : '<span class="label label-success">' . _l('muse_live') . '</span>'; ?></td>
                        <td style="white-space:nowrap;">
                            <?php if (!$t->revoked_at) { ?>
                            <?php echo form_open(admin_url('muse_connector/regenerate_token/' . (int) $t->id), ['style' => 'display:inline', 'onsubmit' => "return confirm('" . html_escape(_l('muse_confirm_regenerate')) . "');"]); ?>
                                <button type="submit" class="btn btn-default btn-sm"><?php echo _l('muse_regenerate'); ?></button>
                            <?php echo form_close(); ?>
                            <?php echo form_open(admin_url('muse_connector/revoke_token/' . (int) $t->id), ['style' => 'display:inline', 'onsubmit' => "return confirm('" . html_escape(_l('muse_confirm_revoke')) . "');"]); ?>
                                <button type="submit" class="btn btn-danger btn-sm"><?php echo _l('muse_revoke'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table></div>
            <?php } ?>

            <hr>
            <?php echo form_open(admin_url('muse_connector/create_token')); ?>
                <div class="form-group" style="max-width:320px;">
                    <label for="name"><?php echo _l('muse_token_name'); ?></label>
                    <input type="text" class="form-control" name="name" id="name" maxlength="100" value="muse-agent">
                </div>
                <p><strong><?php echo _l('muse_scopes'); ?></strong></p>
                <?php foreach (muse_connector_scopes() as $scope) { $id = 'scope-' . str_replace(':', '-', $scope); ?>
                <div class="checkbox checkbox-primary">
                    <input type="checkbox" name="scopes[]" id="<?php echo $id; ?>" value="<?php echo $scope; ?>" <?php echo strpos($scope, 'clients:') === 0 ? 'checked' : ''; ?>>
                    <label for="<?php echo $id; ?>"><code><?php echo $scope; ?></code> <?php echo _l('muse_scope_' . $scope); ?></label>
                </div>
                <?php } ?>
                <button type="submit" class="btn btn-info"><?php echo _l('muse_create_token'); ?></button>
            <?php echo form_close(); ?>
        </div></div>

        <div class="panel_s"><div class="panel-body">
            <h4 class="tw-mt-0"><?php echo _l('muse_settings'); ?></h4>
            <?php echo form_open(admin_url('muse_connector/save_settings')); ?>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="crm_name"><?php echo _l('muse_crm_name'); ?></label>
                        <input type="text" class="form-control" name="crm_name" id="crm_name" maxlength="100" value="<?php echo html_escape(muse_connector_crm_name()); ?>">
                        <p class="text-muted"><small><?php echo _l('muse_crm_name_hint'); ?></small></p>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="due_days"><?php echo _l('muse_due_days'); ?></label>
                        <input type="number" class="form-control" name="due_days" id="due_days" min="1" max="3650" value="<?php echo muse_connector_due_days(); ?>">
                    </div>
                    <?php foreach (['dob_field', 'whatsapp_field'] as $name) { $value = (string) get_option('muse_connector_' . $name); ?>
                    <div class="col-md-6 form-group">
                        <label for="<?php echo $name; ?>"><?php echo _l('muse_' . $name); ?></label>
                        <select class="form-control" name="<?php echo $name; ?>" id="<?php echo $name; ?>">
                            <option value=""><?php echo _l('muse_field_auto'); ?></option>
                            <option value="none" <?php echo $value === 'none' ? 'selected' : ''; ?>><?php echo _l('muse_field_none'); ?></option>
                            <?php foreach ($fields as $f) { ?>
                            <option value="<?php echo (int) $f->id; ?>" <?php echo $value === (string) $f->id ? 'selected' : ''; ?>><?php echo html_escape($f->name . ' (' . $f->fieldto . ')'); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <?php } ?>
                </div>
                <p><strong><?php echo _l('muse_groups'); ?></strong></p>
                <?php foreach (muse_connector_groups() as $group) { ?>
                <div class="checkbox checkbox-primary">
                    <input type="checkbox" name="groups[]" id="group-<?php echo $group; ?>" value="<?php echo $group; ?>" <?php echo muse_connector_group_enabled($group) ? 'checked' : ''; ?>>
                    <label for="group-<?php echo $group; ?>"><?php echo _l('muse_group_' . $group); ?></label>
                </div>
                <?php } ?>
                <p class="text-muted"><small><?php echo _l('muse_writes_hint'); ?></small></p>
                <div class="checkbox checkbox-primary">
                    <input type="checkbox" name="crm_notes" id="crm_notes" value="1" <?php echo get_option('muse_connector_crm_notes') === '1' ? 'checked' : ''; ?>>
                    <label for="crm_notes"><?php echo _l('muse_crm_notes'); ?></label>
                </div>
                <button type="submit" class="btn btn-info"><?php echo _l('submit'); ?></button>
            <?php echo form_close(); ?>
        </div></div>

        <div class="panel_s"><div class="panel-body">
            <h4 class="tw-mt-0"><?php echo _l('muse_audit'); ?></h4>
            <?php if (!$audit['rows']) { ?><p class="text-muted"><?php echo _l('muse_no_audit'); ?></p><?php } else { ?>
            <div class="table-responsive"><table class="table table-striped">
                <thead><tr><th><?php echo _l('muse_when'); ?></th><th><?php echo _l('muse_token'); ?></th><th><?php echo _l('muse_request'); ?></th><th style="width:50%;"><?php echo _l('muse_sent'); ?></th><th><?php echo _l('muse_result'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($audit['rows'] as $row) { ?>
                    <tr>
                        <td style="white-space:nowrap;"><?php echo _dt($row->created_at); ?></td>
                        <td><?php echo html_escape($row->token_name); ?></td>
                        <td><code><?php echo html_escape($row->method . ' ' . $row->endpoint); ?></code></td>
                        <td style="word-break:break-word;"><?php echo html_escape($row->payload); ?></td>
                        <td><?php echo (int) $row->status_code; ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table></div>
            <?php if ($audit['pages'] > 1) { ?>
            <ul class="pager">
                <?php if ($page > 1) { ?><li><a href="<?php echo admin_url('muse_connector?page=' . ($page - 1)); ?>">&laquo;</a></li><?php } ?>
                <li><?php echo $page . ' / ' . $audit['pages']; ?></li>
                <?php if ($page < $audit['pages']) { ?><li><a href="<?php echo admin_url('muse_connector?page=' . ($page + 1)); ?>">&raquo;</a></li><?php } ?>
            </ul>
            <?php } ?>
            <?php } ?>
        </div></div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
