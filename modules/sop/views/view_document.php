<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<style>
.sop-content table { border-collapse: collapse; width: 100%; margin: 8px 0 14px; }
.sop-content table th, .sop-content table td { border: 1px solid #c9d2db; padding: 6px 10px; vertical-align: top; text-align: left; }
.sop-content table th { background-color: #e8eef4; font-weight: 600; }
.sop-content ul { list-style: disc; padding-left: 24px; } .sop-content ol { list-style: decimal; padding-left: 24px; } .sop-content ul ul { list-style: circle; }
.sop-content h3 { margin-top: 22px; padding-bottom: 4px; border-bottom: 1px solid #e3e8ee; }
.sop-content h4 { margin-top: 16px; }
@media print { .sop-content table { page-break-inside: auto; } .sop-content tr { page-break-inside: avoid; } }
</style>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-8">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="tw-flex tw-items-center tw-justify-between tw-flex-wrap tw-gap-2">
                            <div>
                                <h4 class="tw-m-0"><?php echo html_escape($document->title); ?></h4>
                                <span class="label label-<?php echo sop_status_css_class($document->status); ?>"><?php echo sop_status_label($document->status); ?></span>
                                <span class="label label-default">v<?php echo (int) $document->version_number; ?></span>
                                <?php if ((int) $document->requires_acknowledgment === 1) { ?>
                                <span class="label label-info"><?php echo _l('sop_requires_ack_badge'); ?></span>
                                <?php } ?>
                            </div>
                        </div>
                        <hr class="hr-panel-heading">

                        <?php if ($deadlocked) { ?>
                        <div class="alert alert-warning"><?php echo _l('sop_deadlocked'); ?></div>
                        <?php } ?>

                        <?php if ($document->status === 'rejected') { ?>
                        <div class="alert alert-danger">
                            <strong><?php echo _l('sop_rejected_banner'); ?>:</strong>
                            <?php echo html_escape($document->rejection_reason); ?>
                        </div>
                        <?php } elseif ($document->status === 'published' && !empty($document->rejection_reason)) { ?>
                        <div class="alert alert-info">
                            A revision to this SOP was rejected and this previously published version was restored.
                            <strong><?php echo _l('sop_rejection_reason'); ?>:</strong> <?php echo html_escape($document->rejection_reason); ?>
                        </div>
                        <?php } ?>

                        <table class="table">
                            <tr><th style="width:220px;"><?php echo _l('sop_number_label'); ?></th><td><strong><?php echo html_escape((string) $document->sop_number); ?></strong></td></tr>
                            <tr><th><?php echo _l('sop_department'); ?></th><td><?php echo html_escape($department ? $department->name : ''); ?></td></tr>
                            <?php if ($category) { ?>
                            <tr><th><?php echo _l('sop_category'); ?></th><td><?php echo html_escape($category->name); ?></td></tr>
                            <?php } ?>
                            <?php if (!$is_guide && $document->status === 'published') { ?>
                            <tr><th><?php echo _l('sop_last_reviewed'); ?></th><td><?php echo !empty($document->last_reviewed_at) ? _d($document->last_reviewed_at) : '-'; ?></td></tr>
                            <tr><th><?php echo _l('sop_next_review'); ?></th><td><?php echo !empty($document->next_review_date) ? _d($document->next_review_date) : '-'; ?>
                                <?php if ($review_days !== null && $review_days < 0) { ?> <span class="label label-danger"><?php echo _l('sop_review_overdue_tag'); ?></span><?php } elseif ($review_days !== null && $review_days <= 30) { ?> <span class="label label-warning"><?php echo _l('sop_review_due_tag'); ?></span><?php } ?></td></tr>
                            <?php } ?>
                            <tr><th><?php echo _l('sop_author'); ?></th><td><?php echo html_escape(get_staff_full_name($document->author_id)); ?></td></tr>
                            <tr><th><?php echo _l('sop_date_created'); ?></th><td><?php echo _dt($document->date_created); ?></td></tr>
                            <?php if ($document->date_updated) { ?>
                            <tr><th><?php echo _l('sop_date_updated'); ?></th><td><?php echo _dt($document->date_updated); ?></td></tr>
                            <?php } ?>
                        </table>

                        <div class="sop-content">
                            <?php echo $document->content; ?>
                        </div>

                        <?php if (count($attachments) > 0) { ?>
                        <h4 class="tw-mt-4"><?php echo _l('sop_attachments'); ?></h4>
                        <ul class="list-unstyled">
                            <?php foreach ($attachments as $attachment) { ?>
                            <li class="tw-flex tw-items-center tw-gap-2">
                                <a href="<?php echo admin_url('sop/preview_attachment/' . $attachment->id); ?>" target="_blank"><i class="fa fa-paperclip"></i> <?php echo html_escape($attachment->file_name); ?></a>
                                <a href="<?php echo admin_url('sop/download_attachment/' . $attachment->id); ?>" class="text-muted" title="<?php echo _l('sop_download'); ?>"><i class="fa fa-download"></i></a>
                            </li>
                            <?php } ?>
                        </ul>
                        <?php } ?>

                        <?php if (count($versions) > 0) { ?>
                        <h4 class="tw-mt-4"><?php echo _l('sop_version_history'); ?></h4>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?php echo _l('sop_version'); ?></th>
                                    <th><?php echo _l('sop_published_col'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($versions as $version) { ?>
                                <tr>
                                    <td>v<?php echo (int) $version->version_number; ?></td>
                                    <td><?php echo html_escape(_l('sop_published_by', [get_staff_full_name($version->published_by), _dt($version->published_at)])); ?></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                        <?php } ?>
                    </div>
                </div>

                <?php $this->load->view(SOP_MODULE . '/includes/timeline', ['activity_log' => $activity_log]); ?>
            </div>

            <div class="col-md-4">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo _l('sop_status'); ?></h4>
                        <hr class="hr-panel-heading">

                        <?php if ($blocked_reason) { ?>
                        <div class="alert alert-info"><?php echo html_escape($blocked_reason); ?></div>
                        <?php } ?>

                        <?php if ($completion !== null && ($can_view_all || sop_is_department_approver($document->department_id))) { ?>
                        <div class="tw-mb-4">
                            <strong><?php echo _l('sop_compliance_completion'); ?>:</strong>
                            <?php echo $completion['acknowledged']; ?> / <?php echo $completion['required']; ?> (<?php echo $completion['pct']; ?>%)
                            <div class="progress tw-mt-1" style="height:8px;">
                                <div class="progress-bar progress-bar-success" style="width:<?php echo $completion['pct']; ?>%"></div>
                            </div>
                            <a href="<?php echo admin_url('sop/compliance_document/' . $document->id); ?>" class="tw-block tw-mt-1"><?php echo _l('sop_compliance_view_gaps'); ?></a>
                        </div>
                        <?php } ?>

                        <?php if (in_array($document->status, ['draft', 'rejected'], true) && $can_edit) { ?>
                        <?php echo form_open(admin_url('sop/submit_for_review/' . $document->id)); ?>
                            <button type="submit" class="btn btn-primary btn-block"><?php echo _l('sop_submit_for_review'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>

                        <?php if ($can_approve || $can_reject) { ?>
                        <div class="tw-mt-2">
                            <?php if ($can_approve) { ?>
                            <?php echo form_open(admin_url('sop/approve/' . $document->id), ['class' => 'tw-mb-2']); ?>
                                <button type="submit" class="btn btn-success btn-block"><?php echo _l('sop_approve'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } ?>
                            <?php if ($can_reject) { ?>
                            <?php echo form_open(admin_url('sop/reject/' . $document->id)); ?>
                                <textarea name="reason" class="form-control tw-mb-2" placeholder="<?php echo _l('sop_rejection_reason'); ?>" required></textarea>
                                <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('sop_reject'); ?></button>
                            <?php echo form_close(); ?>
                            <?php } ?>
                        </div>
                        <?php } ?>

                        <?php if ($can_acknowledge) { ?>
                        <?php echo form_open(admin_url('sop/acknowledge/' . $document->id), ['class' => 'tw-mt-2']); ?>
                            <button type="submit" class="btn btn-success btn-block"><i class="fa fa-check"></i> <?php echo _l('sop_acknowledge_button'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>

                        <?php if ($can_record_review) { ?>
                        <hr>
                        <h5><?php echo _l('sop_record_review'); ?></h5>
                        <p class="text-muted"><small><?php echo _l('sop_record_review_hint'); ?></small></p>
                        <?php echo form_open(admin_url('sop/record_review/' . $document->id)); ?>
                            <input type="text" name="note" maxlength="255" class="form-control tw-mb-2" required minlength="5" placeholder="<?php echo html_escape(_l('sop_review_note_ph')); ?>">
                            <input type="date" name="next_review_date" class="form-control tw-mb-2" value="<?php echo html_escape(date('Y-m-d', strtotime('+12 months'))); ?>">
                            <button type="submit" class="btn btn-default btn-block" onclick="return confirm('<?php echo html_escape(_l('sop_review_confirm')); ?>');"><?php echo _l('sop_review_btn'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>

                        <?php if (!empty($review_log)) { ?>
                        <hr>
                        <h5><?php echo _l('sop_review_log'); ?></h5>
                        <ul class="list-unstyled">
                        <?php foreach ($review_log as $r) { ?>
                            <li class="tw-mb-2"><small><strong><?php echo _d(substr($r['reviewed_at'], 0, 10)); ?></strong> - <?php echo html_escape(get_staff_full_name($r['reviewed_by'])); ?><br>
                                <?php echo _l('sop_review_outcome_' . $r['outcome']); ?>: <?php echo html_escape((string) $r['note']); ?></small></li>
                        <?php } ?>
                        </ul>
                        <?php } ?>

                        <?php if ($can_edit) { ?>
                        <a href="<?php echo admin_url('sop/document/' . $document->id); ?>" class="btn btn-default btn-block tw-mt-2">
                            <?php echo $document->status === 'published' ? _l('sop_start_revision') : _l('sop_edit_button'); ?>
                        </a>
                        <?php } ?>

                        <?php if ($can_delete) { ?>
                        <?php echo form_open(admin_url('sop/delete/' . $document->id), ['class' => 'tw-mt-2']); ?>
                            <button type="submit" class="btn btn-danger btn-block" onclick="return confirm('<?php echo _l('are_you_sure'); ?>');"><?php echo _l('sop_delete'); ?></button>
                        <?php echo form_close(); ?>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
