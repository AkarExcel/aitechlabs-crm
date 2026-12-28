<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="panel_s">
            <div class="panel-body">
                <div class="clearfix">
                    <a href="<?php echo admin_url('feedback/create'); ?>" class="btn btn-primary pull-right"><i class="fa fa-plus"></i> <?php echo _l('feedback_new'); ?></a>
                    <h4 class="tw-mt-0"><?php echo _l('feedback'); ?></h4>
                    <p class="text-muted"><?php echo _l('feedback_intro'); ?></p>
                </div>
                <?php if ($handler) { ?>
                <ul class="nav nav-tabs">
                    <li class="<?php echo $tab === 'all' ? 'active' : ''; ?>"><a href="<?php echo admin_url('feedback'); ?>"><?php echo _l('feedback_all'); ?></a></li>
                    <li class="<?php echo $tab === 'mine' ? 'active' : ''; ?>"><a href="<?php echo admin_url('feedback?tab=mine'); ?>"><?php echo _l('feedback_mine'); ?></a></li>
                </ul>
                <?php } ?>
                <form method="get" action="<?php echo admin_url('feedback'); ?>" class="form-inline mtop15 mbot15">
                    <?php if ($tab === 'mine') { ?><input type="hidden" name="tab" value="mine"><?php } ?>
                    <input type="text" name="find" class="form-control" placeholder="<?php echo _l('feedback_search'); ?>" value="<?php echo html_escape($f['q']); ?>">
                    <select name="type" class="form-control">
                        <option value=""><?php echo _l('feedback_type') . ': ' . _l('feedback_any'); ?></option>
                        <?php foreach (Feedback_model::TYPES as $t) { ?><option value="<?php echo $t; ?>" <?php echo $f['type'] === $t ? 'selected' : ''; ?>><?php echo _l('feedback_type_' . $t); ?></option><?php } ?>
                    </select>
                    <select name="status" class="form-control">
                        <option value=""><?php echo _l('feedback_status') . ': ' . _l('feedback_any'); ?></option>
                        <?php foreach (Feedback_model::STATUSES as $s) { ?><option value="<?php echo $s; ?>" <?php echo $f['status'] === $s ? 'selected' : ''; ?>><?php echo _l('feedback_status_' . $s); ?></option><?php } ?>
                    </select>
                    <?php if ($tab === 'all') { ?>
                    <select name="from" class="form-control">
                        <option value=""><?php echo _l('feedback_from') . ': ' . _l('feedback_any'); ?></option>
                        <option value="staff" <?php echo $f['from'] === 'staff' ? 'selected' : ''; ?>><?php echo _l('feedback_from_staff'); ?></option>
                        <option value="contact" <?php echo $f['from'] === 'contact' ? 'selected' : ''; ?>><?php echo _l('feedback_from_contact'); ?></option>
                    </select>
                    <?php } ?>
                    <button type="submit" class="btn btn-default"><?php echo _l('feedback_filter'); ?></button>
                </form>
                <?php if (!$items) { ?>
                <p class="text-muted"><?php echo _l('feedback_none'); ?></p>
                <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead><tr>
                            <th><?php echo _l('feedback_title'); ?></th><th><?php echo _l('feedback_type'); ?></th>
                            <?php if ($tab === 'all') { ?><th><?php echo _l('feedback_sent_by'); ?></th><?php } ?>
                            <th><?php echo _l('feedback_status'); ?></th><th><?php echo _l('feedback_updated'); ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($items as $i) { ?>
                            <tr>
                                <td><a href="<?php echo admin_url('feedback/view/' . (int) $i->id); ?>"><?php echo feedback_title($i); ?></a></td>
                                <td><?php echo _l('feedback_type_' . $i->type); ?></td>
                                <?php if ($tab === 'all') { ?><td><?php echo html_escape(get_instance()->feedback_model->person_name($i->author_type, $i->author_id)); ?></td><?php } ?>
                                <td><?php echo feedback_status_label($i->status); ?></td>
                                <td data-order="<?php echo html_escape($i->updated_at); ?>"><?php echo _dt($i->updated_at); ?></td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
