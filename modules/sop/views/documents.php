<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="tw-flex tw-items-center tw-justify-between tw-flex-wrap tw-gap-2">
                            <h4 class="tw-m-0"><?php echo _l('sops'); ?></h4>
                            <?php if ($can_create) { ?>
                            <a href="<?php echo admin_url('sop/document'); ?>" class="btn btn-primary">
                                <i class="fa fa-plus"></i> <?php echo _l('sop_new'); ?>
                            </a>
                            <?php } ?>
                        </div>
                        <hr class="hr-panel-heading">

                        <div class="tw-flex tw-gap-2 tw-mb-4 tw-flex-wrap">
                            <a href="<?php echo admin_url('sop/documents'); ?>" class="btn btn-<?php echo (!$mine && !$pending && !$guides && !$review_due) ? 'primary' : 'default'; ?> btn-sm"><?php echo _l('sop_browse'); ?></a>
                            <a href="<?php echo admin_url('sop/documents?mine=1'); ?>" class="btn btn-<?php echo $mine ? 'primary' : 'default'; ?> btn-sm"><?php echo _l('sop_my_documents'); ?></a>
                            <a href="<?php echo admin_url('sop/documents?pending=1'); ?>" class="btn btn-<?php echo $pending ? 'primary' : 'default'; ?> btn-sm"><?php echo _l('sop_pending_my_approval'); ?></a>
                            <?php if ($can_see_reviews) { ?>
                            <a href="<?php echo admin_url('sop/documents?review=due'); ?>" class="btn btn-<?php echo $review_due ? 'primary' : 'default'; ?> btn-sm"><i class="fa fa-calendar-check-o"></i> <?php echo _l('sop_reviews_due'); ?> <?php if ($review_due_count > 0) { ?><span class="badge" style="background:#d9534f;"><?php echo (int) $review_due_count; ?></span><?php } ?></a>
                            <?php } ?>
                            <?php if ($has_guides) { ?>
                            <a href="<?php echo admin_url('sop/documents?guides=1'); ?>" class="btn btn-<?php echo $guides ? 'primary' : 'info'; ?> btn-sm tw-ml-4"><i class="fa fa-book"></i> <?php echo _l('sop_user_guides'); ?> <span class="badge"><?php echo (int) $guide_count; ?></span></a>
                            <?php } ?>
                        </div>

                        <?php if ($review_due) { ?>
                        <div class="alert alert-warning"><i class="fa fa-calendar-check-o"></i> <?php echo _l('sop_reviews_due_hint'); ?></div>
                        <?php } ?>
                        <?php if ($guides) { ?>
                        <div class="alert alert-info"><i class="fa fa-book"></i> <?php echo _l('sop_user_guides_hint'); ?></div>
                        <?php } ?>

                        <form method="get" action="<?php echo admin_url('sop/documents'); ?>" class="tw-flex tw-gap-2 tw-mb-4 tw-flex-wrap">
                            <?php if ($mine) { ?><input type="hidden" name="mine" value="1"><?php } ?>
                            <?php if ($pending) { ?><input type="hidden" name="pending" value="1"><?php } ?>
                            <?php if ($guides) { ?><input type="hidden" name="guides" value="1"><?php } ?>
                            <?php if ($this->input->get('department_id')) { ?><input type="hidden" name="department_id" value="<?php echo (int) $this->input->get('department_id'); ?>"><?php } ?>
                            <?php if ($this->input->get('status')) { ?><input type="hidden" name="status" value="<?php echo html_escape($this->input->get('status')); ?>"><?php } ?>
                            <input type="text" name="search" class="form-control tw-w-auto" style="min-width:220px;" placeholder="<?php echo _l('sop_search_placeholder'); ?>" value="<?php echo html_escape($search); ?>">
                            <button type="submit" class="btn btn-default"><i class="fa fa-search"></i> <?php echo _l('sop_search_button'); ?></button>
                            <?php if ($search !== '') { ?>
                            <a href="<?php echo admin_url('sop/documents' . ($mine ? '?mine=1' : ($pending ? '?pending=1' : ($guides ? '?guides=1' : '')))); ?>" class="btn btn-default"><?php echo _l('sop_search_clear'); ?></a>
                            <?php } ?>
                        </form>

                        <div class="tw-flex tw-gap-2 tw-mb-4 tw-flex-wrap">
                            <select class="form-control tw-w-auto" onchange="if(this.value){window.location=this.value;}">
                                <option value=""><?php echo _l('sop_all_departments'); ?></option>
                                <?php foreach ($departments as $department) { ?>
                                <option value="<?php echo admin_url('sop/documents?' . ($guides ? 'guides=1&' : '') . 'department_id=' . $department['departmentid']); ?>" <?php echo (int) $this->input->get('department_id') === (int) $department['departmentid'] ? 'selected' : ''; ?>><?php echo html_escape($department['name']); ?></option>
                                <?php } ?>
                            </select>
                            <select class="form-control tw-w-auto" onchange="if(this.value){window.location=this.value;}">
                                <option value=""><?php echo _l('sop_all_statuses'); ?></option>
                                <?php foreach (['draft', 'pending_review', 'published', 'rejected'] as $status_option) { ?>
                                <option value="<?php echo admin_url('sop/documents?' . ($guides ? 'guides=1&' : '') . 'status=' . $status_option); ?>" <?php echo $this->input->get('status') === $status_option ? 'selected' : ''; ?>><?php echo sop_status_label($status_option); ?></option>
                                <?php } ?>
                            </select>
                        </div>

                        <table class="table">
                            <thead>
                                <tr>
                                    <th><?php echo _l('sop_number_label'); ?></th>
                                    <th><?php echo _l('sop_title_field'); ?></th>
                                    <th><?php echo _l('sop_department'); ?> &raquo; <?php echo _l('sop_category'); ?></th>
                                    <th><?php echo _l('sop_status'); ?></th>
                                    <th><?php echo _l('sop_version'); ?></th>
                                    <th><?php echo _l('sop_author'); ?></th>
                                    <th><?php echo _l('sop_next_review'); ?></th>
                                    <th><?php echo _l('sop_date_updated'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($documents as $document) { ?>
                                <tr>
                                    <td class="text-nowrap"><small><?php echo html_escape((string) $document->sop_number); ?></small></td>
                                    <td>
                                        <a href="<?php echo admin_url('sop/view/' . $document->id); ?>"><?php echo html_escape($document->title); ?></a>
                                        <?php if ($document->status === 'pending_review' && sop_deadlocked($document)) { ?>
                                        <span class="label label-warning" data-toggle="tooltip" title="<?php echo _l('sop_deadlocked'); ?>"><i class="fa fa-exclamation-triangle"></i></span>
                                        <?php } ?>
                                        <?php if ((int) $document->requires_acknowledgment === 1) { ?>
                                        <span class="label label-default" data-toggle="tooltip" title="<?php echo _l('sop_requires_acknowledgment'); ?>"><i class="fa fa-check-square-o"></i></span>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo html_escape($document->department_name); ?><?php echo $document->category_name ? ' &raquo; ' . html_escape($document->category_name) : ''; ?></td>
                                    <td><span class="label label-<?php echo sop_status_css_class($document->status); ?>"><?php echo sop_status_label($document->status); ?></span></td>
                                    <td><?php echo (int) $document->version_number; ?></td>
                                    <td><?php echo html_escape(trim($document->firstname . ' ' . $document->lastname)); ?></td>
                                    <td data-order="<?php echo html_escape((string) $document->next_review_date); ?>"><?php
                                        $rd = ($document->status === 'published' && !empty($document->next_review_date) && !sop_is_guide_doc($document)) ? sop_review_days($document) : null;
                                        if ($rd === null) { echo '-'; } else { echo _d($document->next_review_date); if ($rd < 0) { echo ' <span class="label label-danger">' . _l('sop_review_overdue_tag') . '</span>'; } elseif ($rd <= 30) { echo ' <span class="label label-warning">' . _l('sop_review_due_tag') . '</span>'; } }
                                    ?></td>
                                    <td><?php echo _dt($document->date_updated ?: $document->date_created); ?></td>
                                </tr>
                                <?php } ?>
                                <?php if (empty($documents)) { ?>
                                <tr>
                                    <td colspan="6" class="text-muted text-center"><?php echo _l('sop_no_documents_found'); ?></td>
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
