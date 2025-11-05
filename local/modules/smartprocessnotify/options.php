<?php
use Bitrix\Main\Config\Option;

$moduleId = 'smartprocessnotify';

if ($REQUEST_METHOD == "POST" && check_bitrix_sessid()) {
    Option::set($moduleId, 'notify_email', $_POST['notify_email']);
}

$notifyEmail = Option::get($moduleId, 'notify_email', '');

?>
<form method="POST">
    <?=bitrix_sessid_post()?>
    Email для уведомлений: <input type="text" name="notify_email" value="<?=htmlspecialcharsbx($notifyEmail)?>">
    <input type="submit" value="Сохранить">
</form>
