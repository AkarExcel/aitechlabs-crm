<?php defined('BASEPATH') or exit('No direct script access allowed');
// $action = form target, $old = values to keep after an error
$val = function ($k) use ($old) { return html_escape((string) ($old[$k] ?? '')); };
?>
<?php echo form_open_multipart($action, ['id' => 'fb-form']); ?>
<div class="form-group">
    <label for="fb-type"><?php echo _l('feedback_type'); ?></label>
    <select name="type" id="fb-type" class="form-control" required>
        <?php foreach (Feedback_model::TYPES as $t) { ?>
        <option value="<?php echo $t; ?>" data-hint="<?php echo html_escape(_l('feedback_hint_' . $t)); ?>" <?php echo ($old['type'] ?? '') === $t ? 'selected' : ''; ?>><?php echo _l('feedback_type_' . $t); ?></option>
        <?php } ?>
    </select>
</div>
<div class="form-group">
    <label for="fb-title"><?php echo _l('feedback_title'); ?></label>
    <input type="text" name="title" id="fb-title" class="form-control" maxlength="150" minlength="5" required value="<?php echo $val('title'); ?>" placeholder="<?php echo html_escape(_l('feedback_title_hint')); ?>">
</div>
<div class="form-group">
    <label for="fb-area"><?php echo _l('feedback_area'); ?></label>
    <input type="text" name="area" id="fb-area" class="form-control" maxlength="120" value="<?php echo $val('area'); ?>" placeholder="<?php echo html_escape(_l('feedback_area_hint')); ?>">
</div>
<div class="form-group">
    <label for="fb-body"><?php echo _l('feedback_details'); ?></label>
    <p class="text-muted" id="fb-hint"></p>
    <textarea name="body" id="fb-body" class="form-control" rows="7" maxlength="5000" minlength="10" required><?php echo $val('body'); ?></textarea>
</div>
<div class="form-group">
    <label for="fb-files"><?php echo _l('feedback_files'); ?></label>
    <input type="file" name="files[]" id="fb-files" class="form-control" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf">
    <p class="text-muted"><small><?php echo _l('feedback_files_hint'); ?></small></p>
</div>
<button type="submit" class="btn btn-primary"><?php echo _l('feedback_send'); ?></button>
<?php echo form_close(); ?>
<script>
(function () {
    var s = document.getElementById('fb-type'), h = document.getElementById('fb-hint');
    function show() { h.textContent = s.options[s.selectedIndex].getAttribute('data-hint'); }
    s.addEventListener('change', show); show();
})();
</script>
