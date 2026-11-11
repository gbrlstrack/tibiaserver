<?php
/**
 * PHP Info
 *
 * @package   MyAAC
 * @author    Slawkens <slawkens@gmail.com>
 * @copyright 2023 MyAAC
 */
defined('MYAAC') or die('Direct access not allowed!');
$title = 'PHP Info';

if (!function_exists('phpinfo')) { ?>
	<b>phpinfo()</b> function is disabled in your webserver config.<br/>
	You can enable it by editing <b>php.ini</b> file.
	<?php return;
}
?>
<div class="box ea-panel">
    <div class="box-body">
        <iframe title="PHP configuration" src="<?php echo BASE_URL; ?>admin/tools/phpinfo.php" width="1024" height="550" style="width:100%;max-width:100%;border:0;"></iframe>
    </div>
</div>
