<?php
$arModuleVersion = [];
include __DIR__ . '/install/version.php';

$arModuleDescription = [
    'VERSION' => $arModuleVersion['VERSION'],
    'VERSION_DATE' => $arModuleVersion['VERSION_DATE'],
    'NAME' => 'Уведомление Smart-процесса',
    'DESCRIPTION' => 'Создает смарт-процесс и бизнес-процесс для уведомления при добавлении элемента.',
    'PARTNER_NAME' => '',
    'PARTNER_URI' => '',
];
