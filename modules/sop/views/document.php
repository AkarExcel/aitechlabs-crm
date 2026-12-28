<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <?php echo form_open_multipart(admin_url('sop/document' . (isset($document) ? '/' . $document->id : '')), ['id' => 'sop-document-form']); ?>
        <div class="row">
            <div class="col-md-9">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4><?php echo $title; ?></h4>
                        <hr class="hr-panel-heading">

                        <?php if ($was_published) { ?>
                        <div class="alert alert-info">
                            <?php echo _l('sop_start_revision'); ?> - <?php echo _l('sop_revision_started_log'); ?>.
                        </div>
                        <?php } ?>

                        <?php echo render_input('title', 'sop_title_field', isset($document) ? $document->title : '', 'text', ['required' => true]); ?>

                        <div class="row">
                            <div class="col-md-6">
                                <?php
                                $department_options = [];
                                foreach ($departments as $dept) {
                                    $is_authorable = in_array((int) $dept['departmentid'], $department_ids, true);
                                    // Always include the document's OWN current department when
                                    // editing, even if it's since fallen outside the author's
                                    // authorable set (e.g. their department assignment changed) -
                                    // otherwise the select would silently omit the current value.
                                    $is_current = isset($document) && (int) $dept['departmentid'] === (int) $document->department_id;
                                    if ($is_authorable || $is_current) {
                                        $department_options[] = $dept;
                                    }
                                }
                                // NOTE: render_select()'s $select_attrs['id'] actually
                                // becomes the HTML `name=` attribute, not `id=` (the
                                // <select>'s id is always forced to the first param) -
                                // a real quirk in application/helpers/fields_helper.php.
                                // Passing 'id' here would silently rename the submitted
                                // field away from 'department_id'. The DOM id the JS
                                // below targets is therefore just '#department_id'.
                                echo render_select(
                                    'department_id',
                                    $department_options,
                                    ['departmentid', 'name'],
                                    'sop_department',
                                    isset($document) ? $document->department_id : '',
                                    ['required' => true]
                                );
                                ?>
                            </div>
                            <div class="col-md-6">
                                <?php
                                // Optional - a document doesn't need a category, only a
                                // department. Leaving it unselected is a normal, valid state
                                // (no 'required' attribute here, unlike department above).
                                echo render_select(
                                    'category_id',
                                    $categories,
                                    ['id', 'name'],
                                    'sop_category',
                                    isset($document) ? $document->category_id : ''
                                );
                                ?>
                            </div>
                        </div>

                        <label><?php echo _l('sop_content'); ?></label>
                        <?php echo render_textarea('content', '', isset($document) ? $document->content : sop_default_template(), [], [], '', 'tinymce tinymce-manual'); ?>

                        <div class="row tw-mt-4">
                            <?php if (isset($document)) { ?>
                            <div class="col-md-4">
                                <label class="control-label"><?php echo _l('sop_number_label'); ?></label>
                                <?php if (is_admin()) { ?>
                                <input type="text" name="sop_number" class="form-control" maxlength="40" value="<?php echo html_escape((string) $document->sop_number); ?>">
                                <p class="text-muted"><small><?php echo _l('sop_number_admin_hint'); ?></small></p>
                                <?php } else { ?>
                                <p class="form-control-static"><strong><?php echo html_escape((string) $document->sop_number); ?></strong></p>
                                <?php } ?>
                            </div>
                            <?php } else { ?>
                            <div class="col-md-4">
                                <label class="control-label"><?php echo _l('sop_number_label'); ?></label>
                                <p class="form-control-static text-muted"><?php echo _l('sop_number_auto'); ?></p>
                            </div>
                            <?php } ?>
                            <div class="col-md-4">
                                <label class="control-label"><?php echo _l('sop_next_review'); ?></label>
                                <input type="date" name="proposed_review_date" class="form-control" value="<?php echo html_escape($review_default); ?>">
                                <p class="text-muted"><small><?php echo _l('sop_next_review_hint'); ?></small></p>
                            </div>
                        </div>

                        <div class="tw-mt-4">
                            <div class="checkbox">
                                <input type="checkbox" name="requires_acknowledgment" id="requires_acknowledgment" value="1" <?php echo (isset($document) && (int) $document->requires_acknowledgment === 1) ? 'checked' : ''; ?>>
                                <label for="requires_acknowledgment"><?php echo _l('sop_requires_acknowledgment'); ?></label>
                            </div>
                            <small class="text-muted"><?php echo _l('sop_requires_acknowledgment_hint'); ?></small>
                        </div>

                        <div class="tw-mt-2">
                            <div class="checkbox">
                                <input type="checkbox" name="applies_to_all_staff" id="applies_to_all_staff" value="1" <?php echo (isset($document) && (int) $document->applies_to_all_staff === 1) ? 'checked' : ''; ?>>
                                <label for="applies_to_all_staff"><?php echo _l('sop_applies_to_all_staff'); ?></label>
                            </div>
                            <small class="text-muted"><?php echo _l('sop_applies_to_all_staff_hint'); ?></small>
                        </div>

                        <div class="tw-mt-4">
                            <label><?php echo _l('sop_attachments'); ?></label>
                            <input type="file" name="attachments[]" multiple class="form-control">
                        </div>

                        <?php if (!empty($attachments)) { ?>
                        <ul class="list-unstyled tw-mt-2">
                            <?php foreach ($attachments as $attachment) { ?>
                            <li><i class="fa fa-paperclip"></i> <?php echo html_escape($attachment->file_name); ?></li>
                            <?php } ?>
                        </ul>
                        <?php } ?>
                    </div>
                    <div class="panel-footer text-right">
                        <?php if ($was_published) { ?>
                        <button type="submit" name="intent" value="submit" class="btn btn-primary"><?php echo _l('sop_submit_revision'); ?></button>
                        <?php } else { ?>
                        <button type="submit" name="intent" value="draft" class="btn btn-default"><?php echo _l('sop_save_draft'); ?></button>
                        <button type="submit" name="intent" value="submit" class="btn btn-primary"><?php echo _l('sop_submit_for_review'); ?></button>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
        <?php echo form_close(); ?>
    </div>
</div>
<?php init_tail(); ?>
<script>
"use strict";
jQuery(function ($) {
    var $department = $('#department_id');
    var $category = $('#category_id');
    var preselectedCategoryId = <?php echo isset($document) ? (int) $document->category_id : 0; ?>;

    function loadCategories(departmentId, preselect) {
        if (!departmentId) {
            $category.html('<option value=""><?php echo _l('sop_select_department_first'); ?></option>');
            $category.selectpicker('refresh');
            return;
        }

        $.get('<?php echo admin_url('sop/get_categories_for_department'); ?>', { department_id: departmentId }, function (categories) {
            var options = '<option value=""><?php echo _l('dropdown_non_selected_tex'); ?></option>';
            $.each(categories, function (i, category) {
                options += '<option value="' + category.id + '">' + category.name + '</option>';
            });
            $category.html(options);
            $category.selectpicker('refresh');
            if (preselect) {
                $category.selectpicker('val', String(preselect));
            }
        }, 'json');
    }

    $department.on('change', function () {
        loadCategories($(this).val(), false);
    });

    if ($department.val()) {
        loadCategories($department.val(), preselectedCategoryId);
    }

    init_editor('#content', {
        toolbar_sticky: true,
    });
});
</script>
</body>
</html>
