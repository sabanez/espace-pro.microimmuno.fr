<?php
do_action( 'ump_admin_after_top_menu_add_ons' );
?>
<form action="" method="post">
	<div class="ihc-stuffbox">
		<h3 class="ihc-h3">Redirect Back</h3>
		<div class="inside">

			<div class="iump-form-line">
				<h2><?php esc_html_e('Activate/Hold ', 'ump_rb');?> Redirect Back <?php esc_html_e(' Integration', 'ump_rb'); ?></h2>
				<p><?php esc_html_e('Once this extension activated, default redirection after login or register process will be changed and will redirect the user to previous page where access have been restricted for a visitor.', 'ump_rb');?></p>
				<label class="iump_label_shiwtch iump_checkbox">
					<?php $checked = ($data['ump_rb-enabled']) ? 'checked' : '';?>
					<input type="checkbox" class="iump-switch" onClick="iumpCheckAndH(this, '#ump_rb-enabled');" <?php echo $checked;?> />
					<div class="switch"></div>
				</label>
				<input type="hidden" name="ump_rb-enabled" value="<?php echo $data['ump_rb-enabled'];?>" id="ump_rb-enabled" />
			</div>

			<div class="ihc-wrapp-submit-bttn iump_submit">
				<input id="ihc_submit_bttn" type="submit" value="<?php esc_html_e('Save Changes', 'ump_rb');?>" name="ihc_save" class="button button-primary button-large" />
			</div>

		</div>
	</div>

</form>
<?php
