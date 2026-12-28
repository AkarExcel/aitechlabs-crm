<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="tw-flex tw-items-center tw-justify-between tw-flex-wrap tw-gap-2">
                            <h4 class="tw-m-0"><?php echo _l('fund_requests'); ?></h4>
                            <?php if ($can_create) { ?>
                            <a href="<?php echo admin_url('fund_request/request'); ?>" class="btn btn-primary">
                                <i class="fa fa-plus"></i> <?php echo _l('fund_request_new_request'); ?>
                            </a>
                            <?php } ?>
                        </div>
                        <hr class="hr-panel-heading">

                        <div class="tw-flex tw-gap-2 tw-mb-4 tw-flex-wrap">
                            <a href="<?php echo admin_url('fund_request/requests'); ?>" class="btn btn-<?php echo (!$mine && !$awaiting && empty($part)) ? 'primary' : 'default'; ?> btn-sm"><?php echo _l('fund_request_all_requests'); ?></a>
                            <a href="<?php echo admin_url('fund_request/requests?mine=1'); ?>" class="btn btn-<?php echo $mine ? 'primary' : 'default'; ?> btn-sm"><?php echo _l('fund_request_my_requests'); ?></a>
                            <a href="<?php echo admin_url('fund_request/requests?awaiting=1'); ?>" class="btn btn-<?php echo $awaiting ? 'primary' : 'default'; ?> btn-sm"><?php echo _l('fund_request_awaiting_my_action'); ?></a>
                            <a href="<?php echo admin_url('fund_request/requests?part=1'); ?>" class="btn btn-<?php echo !empty($part) ? 'primary' : 'default'; ?> btn-sm"><?php echo _l('fund_request_part_disbursed_filter'); ?></a>
                        </div>

                        <?php
                        $statuses = [];
                        foreach (array_merge(fund_request_pending_statuses(), ['disbursed', 'rejected', 'cancelled']) as $st) {
                            $statuses[$st] = fund_request_status_label($st);
                        }
                        $statuses['part_disbursed'] = _l('fund_request_status_part_disbursed');
                        $statuses['on_hold']        = _l('fund_request_on_hold_badge');
                        $this->load->view(FUND_REQUEST_MODULE . '/includes/list_search', [
                            'search_action'      => admin_url('fund_request/requests'),
                            'search_placeholder' => _l('fund_request_search_placeholder'),
                            'search_statuses'    => $statuses,
                            'keep'               => array_filter(['mine' => $mine ? 1 : '', 'awaiting' => $awaiting ? 1 : '', 'part' => !empty($part) ? 1 : '']),
                            'found'              => count($requests),
                        ]);
                        ?>

                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?php echo _l('fund_request_reference'); ?></th>
                                    <th><?php echo _l('fund_request_title'); ?></th>
                                    <?php if ($can_view_all) { ?>
                                    <th><?php echo _l('fund_request_requested_by'); ?></th>
                                    <?php } ?>
                                    <th><?php echo _l('fund_request_total'); ?></th>
                                    <th><?php echo _l('fund_request_status'); ?></th>
                                    <th><?php echo _l('fund_request_date_submitted'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($requests as $r) { ?>
                                <tr>
                                    <td><a href="<?php echo admin_url('fund_request/view/' . $r->id); ?>"><?php echo html_escape($r->reference_no); ?></a>
                                        <?php if (fund_request_stage_deadlocked($r)) { ?>
                                        <span class="label label-warning" data-toggle="tooltip" title="<?php echo _l('fund_request_stage_deadlocked', fund_request_role_labels_for_status($r->status)); ?>"><i class="fa fa-exclamation-triangle"></i></span>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo html_escape($r->title); ?></td>
                                    <?php if ($can_view_all) { ?>
                                    <td><?php echo html_escape(trim($r->firstname . ' ' . $r->lastname)); ?></td>
                                    <?php } ?>
                                    <td><?php echo fund_request_format_amount($r->total_amount, $r->currency); ?></td>
                                    <td>
                                        <span class="label label-<?php echo fund_request_display_status_css($r); ?>">
                                            <?php echo fund_request_display_status($r); ?>
                                        </span>
                                        <?php if (fund_request_is_part_paid($r)) { ?>
                                        <br><small class="text-muted"><?php echo _l('fund_request_paid_of', [fund_request_format_amount($r->amount_paid, $r->currency), fund_request_format_amount($r->total_amount, $r->currency)]); ?></small>
                                        <?php } ?>
                                        <?php if (!empty($r->blocked)) { ?>
                                        <span class="label label-danger" data-toggle="tooltip" title="<?php echo html_escape($r->blocked_reason); ?>"><i class="fa fa-lock"></i> <?php echo _l('fund_request_on_hold_badge'); ?></span>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo _dt($r->date_created); ?></td>
                                </tr>
                                <?php } ?>
                                <?php if (empty($requests)) { ?>
                                <tr>
                                    <td colspan="<?php echo $can_view_all ? 6 : 5; ?>" class="text-muted text-center"><?php echo _l($is_searching ? 'fund_request_search_none' : 'fund_request_no_requests'); ?></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
