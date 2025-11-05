<?php
use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\SystemException;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Bizproc\WorkflowTemplateTable;

class SmartProcessNotify extends CModule
{
    public function __construct()
    {
        $this->MODULE_ID = 'smartprocessnotify';
        $this->MODULE_NAME = 'SmartProcessNotify';
        $this->MODULE_VERSION = '1.0.0';
        $this->MODULE_DESCRIPTION = 'Модуль создаёт смарт-процесс и бизнес-процесс с уведомлением';

        $this->DYNAMIC_TYPE = 'SMART_NOTIFY';
        $this->USER_ID = 1;
        $this->BP_NAME = 'Уведомление при добавлении элемента';
        $this->LOG_FILE = __DIR__ . '/install_log.txt';
    }

    private function log($msg)
    {
        file_put_contents(
            $this->LOG_FILE,
            '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL,
            FILE_APPEND
        );
    }

    public function DoInstall()
    {
        $this->log("=== Начало установки модуля ===");

        try {
            Loader::includeModule('crm');
            Loader::includeModule('bizproc');

            $resInstall = $this->install();
            if (!$resInstall) {
                return;
            }

            ModuleManager::registerModule($this->MODULE_ID);

            $this->log("✅ Модуль успешно зарегистрирован.");
        } catch (\Throwable $e) {
            $this->log("❌ Ошибка установки: " . $e->getMessage());
            //$this->uninstall();
            throw new SystemException("Не удалось создать смарт-процесс и бизнес-процесс.");
        }
    }

    private function install()
    {
        $this->log("Установка");

        $typeId = $this->createSmartProcess();
        if (!$typeId) {
            return;
        }

        $entityTypeId = null;
        $res = TypeTable::getList(['filter' => ['=ID' => $typeId]]);

        if ($type = $res->fetch()) {
            $entityTypeId = (int)$type["ENTITY_TYPE_ID"];
        }

        $resUF = $this->createUserFields($typeId);
        if (!$resUF) {
            return;
        }

        $resWF = $this->createWorkflow($entityTypeId);

        if (!$resWF) {
            return;
        }

        $this->log("Установка завершена.");
        return true;
    }

    private function createSmartProcess()
    {
        // Проверка существующего типа
        $res = TypeTable::getList(['filter' => ['=CODE' => $this->DYNAMIC_TYPE]]);
        if ($type = $res->fetch()) {
            $this->log("Тип уже существует, ID={$type['ID']}.");
            return;
        }

        $this->log("Создаём тип {$this->DYNAMIC_TYPE}...");

        $addResult = TypeTable::add([
            'NAME' => 'Notification',
            'CODE' => $this->DYNAMIC_TYPE,
            'TITLE' => 'Уведомление',
            'IS_ENABLED' => 'Y',
            'ENTITY_TYPE_ID' => TypeTable::getNextAvailableEntityTypeId(),
            'CREATED_BY' => CurrentUser::get()->getId(),
            'IS_CATEGORIES_ENABLED' => 'Y',
            'IS_STAGES_ENABLED' => 'Y',
            'IS_RECYCLEBIN_ENABLED' => 'Y',
            'IS_AUTOMATION_ENABLED' => 'Y',
            'IS_BIZ_PROC_ENABLED' => 'Y',

        ]);

        if (!$addResult->isSuccess()) {
            throw new SystemException('Ошибка при создании типа: ' . implode(', ', $addResult->getErrorMessages()));
            return;
        }

        $typeId = $addResult->getId();
        $this->log("Тип создан: ID={$typeId}");

        return (int)$typeId;
    }

    private function createUserFields($typeId)
    {
        $this->log("Создание пользоватнеельских свойств.");

        // Добавление пользовательских полей
        $entityId = 'CRM_' . $typeId;

        $fieldsToAdd = [
            [
                'ENTITY_ID' => $entityId,
                'FIELD_NAME' => 'UF_TITLE',
                'USER_TYPE_ID' => 'string',
                'SORT' => 100,
                'MULTIPLE' => 'N',
                'MANDATORY' => 'Y',
                'EDIT_FORM_LABEL' => ['ru' => 'Название'],
            ],
            [
                'ENTITY_ID' => $entityId,
                'FIELD_NAME' => 'UF_DESCRIPTION',
                'USER_TYPE_ID' => 'string',
                'MULTIPLE' => 'N',
                'EDIT_FORM_LABEL' => ['ru' => 'Описание'],
            ],
            [
                'ENTITY_ID' => $entityId,
                'FIELD_NAME' => 'UF_STATUS',
                'USER_TYPE_ID' => 'enumeration',
                'MULTIPLE' => 'N',
                'EDIT_FORM_LABEL' => ['ru' => 'Статус'],
            ],
            [
                'ENTITY_ID' => $entityId,
                'FIELD_NAME' => 'UF_CUSTOM_FIELD',
                'USER_TYPE_ID' => 'string',
                'MULTIPLE' => 'N',
                'EDIT_FORM_LABEL' => ['ru' => 'Произвольное поле'],
            ],
        ];

        $oUserTypeEntity    = new CUserTypeEntity();

        foreach ($fieldsToAdd as $f) {

            try {

                $fieldId = $oUserTypeEntity->Add($f);

                if (!$fieldId) {
                    $error = $GLOBALS['APPLICATION']->GetException();
                    $errorMessage = $error ? $error->GetString() : 'Неизвестная ошибка';
                    $this->log("Ошибка добавления поля {$f['FIELD_NAME']}: {$errorMessage}");
                    continue;
                }

                $this->log('Поле ' . $f['FIELD_NAME'] . ' добавлено, ID=' . $fieldId);

                if ($f['FIELD_NAME'] === 'UF_STATUS') {
                    $obEnum = new CUserFieldEnum();
                    $obEnum->SetEnumValues($fieldId, [
                        'n1' => [
                            'XML_ID' => 'NEW',
                            'VALUE' => 'Новый',
                            'DEF' => 'Y',
                            'SORT' => 100,
                        ],
                        'n2' => [
                            'XML_ID' => 'WORK',
                            'VALUE' => 'В работе',
                            'DEF' => 'N',
                            'SORT' => 200,
                        ],
                        'n3' => [
                            'XML_ID' => 'COMPLETE',
                            'VALUE' => 'Завершен',
                            'DEF' => 'N',
                            'SORT' => 300,
                        ],
                    ]);
                }

            } catch (\Throwable $e) {
                $this->log('Исключение при добавлении поля ' . $f['FIELD_NAME'] . ': ' . $e->getMessage());

                return;
            }
        }

        return true;
    }

    private function createWorkflow($typeId)
    {
        $this->log("Создание бизнес-процесса.");

        if(!$typeId){
            return;
        }

        $documentType = ['crm', 'Bitrix\Crm\Integration\BizProc\Document\Dynamic', 'DYNAMIC_'.$typeId];

        $res = CBPWorkflowTemplateLoader::GetList(
            [],
            ['DOCUMENT_TYPE' => $documentType, 'NAME' => $this->BP_NAME],
            false,
            ['nTopCount' => 1],
            ['ID','NAME']
        );

        if ($item = $res->Fetch()) {
            $this->log("Шаблон БП уже существует, ID={$item['ID']}.");
            return $item['ID'];
        }

        $this->log("Создаём шаблон БП {$this->BP_NAME}...");

        $documentTemplate = array(
            array(
                "Type"       => "SequentialWorkflowActivity",
                "Name"       => "Template",
                'Properties' => array(),
                'Children'   => array(
                    Array
                    (
                        "Type"       => "MailActivity",
                        "Name"       => "MailActivity1",
                        "Properties" => Array
                        (
                            "MailSubject"       => "Создан элемент: {=Document:TITLE}",
                            "MailText"          => "Название: {=Document:TITLE}<br>Поле: {=Document:UF_CUSTOM_FIELD}<br><a href='{=Document:DETAIL_URL}'>Открыть</a>",
                            "MailMessageType"   => 'html',
                            "MailCharset"       => "utf-8",
                            "MailUserFrom"      => '',
                            "MailUserFromArray" => Array('user_'.$this->USER_ID),
                            "MailUserTo"      => '',
                            "MailUserToArray" => Array('user_'.$this->USER_ID),
                            "Title" => $this->BP_NAME
                        )

                    ),
                )
            )
        );

        $arFields = array(
            'DOCUMENT_TYPE' => $documentType,
            'AUTO_EXECUTE' => 1,
            'NAME' => $this->BP_NAME,
            'TEMPLATE' => $documentTemplate,
            "USER_ID" => $this->USER_ID,
            "MODIFIER_USER_ID" => $this->USER_ID
        );

        $id = CBPWorkflowTemplateLoader::Add($arFields);
        if ($id > 0) {
            $this->log("Шаблон БП '{$this->BP_NAME}' добавлен успешно, ID={$id}");
            return $id;
        } else {
            global $APPLICATION;
            $err = $APPLICATION->GetException();
            $msg = $err ? $err->GetString() : 'неизвестная ошибка при добавлении БП';
            $this->log("Ошибка добавления шаблона БП: " . $msg);
            return false;
        }

    }

    public function DoUninstall()
    {
        $this->log("=== Попытка удаления модуля ===");

        try {
            Loader::includeModule('crm');
            Loader::includeModule('bizproc');

            $resUninstall = $this->uninstall();

            if (!$resUninstall) {
                return;
            }

            ModuleManager::unRegisterModule($this->MODULE_ID);

            $this->log("✅ Модуль удалён.");
        } catch (\Throwable $e) {
            $this->log("❌ Ошибка удаления: " . $e->getMessage());
            throw new SystemException("Не удалось удалить смарт-процесс и бизнес-процесс.");
        }
    }

    private function uninstall()
    {
        $this->log("Попытка отката...");

        try {

            $res = TypeTable::getList(['filter' => ['=CODE' => $this->DYNAMIC_TYPE]]);

            $typeId = null;
            $entityTypeId = null;
            if ($type = $res->fetch()) {
                $typeId = (int)$type['ID'];
                $entityTypeId = (int)$type["ENTITY_TYPE_ID"];
            }

            $resWF = $this->removeWorkflow($entityTypeId);
            if (!$resWF) {
                return;
            }

            $resUF = $this->removeUserFields($typeId);
            if (!$resUF) {
                return;
            }

            $resSP = $this->removeSmartProcess($typeId);
            if (!$resSP) {
                return;
            }

        } catch (\Throwable $e) {
            $message = "Ошибка при откате: " . $e->getMessage();
            $GLOBALS["APPLICATION"]->ThrowException($message);
            $this->log($message);
            return false;
        }

        $this->log("Откат завершён.");
        return true;
    }

    private function removeWorkflow($typeId)
    {
        $this->log("Удаление бизнес-процесса");

        try {
            $res = WorkflowTemplateTable::getList([
                'filter' => [
                    '=NAME' => $this->BP_NAME,
                    '=DOCUMENT_TYPE' => ['crm', 'Bitrix\Crm\Integration\BizProc\Document\Dynamic', 'DYNAMIC_' . $typeId],
                ]
            ]);

            while ($tpl = $res->fetch()) {
                WorkflowTemplateTable::delete($tpl['ID']);
                $this->log("Удалён бизнес-процесс ID {$tpl['ID']}");
            }

            $this->log("Бизнес-процесс успешно создан.");

        } catch (\Throwable $e) {
            $message = "Ошибка при удалении БП: " . $e->getMessage();
            $GLOBALS["APPLICATION"]->ThrowException($message);
            $this->log($message);
            return false;
        }

        return true;
    }

    private function removeUserFields($typeId)
    {
        $this->log("Удаление UF...");

        try {

            $fields = ['UF_TITLE', 'UF_DESCRIPTION', 'UF_STATUS', 'UF_CUSTOM_FIELD'];

            $oUserTypeEntity = new CUserTypeEntity();

            // Удаление пользовательских полей
            $entityId = 'CRM_' . $typeId;
            foreach ($fields as $code) {
                $field = $oUserTypeEntity::GetList([], ['ENTITY_ID' => $entityId, 'FIELD_NAME' => $code])->Fetch();
                if ($field && $field['ID']) {
                    // сперва enum если есть
                    if ($field['USER_TYPE']['BASE_TYPE'] === 'enum')
                    {
                        $enumField = new \CUserFieldEnum;
                        $enumField->DeleteFieldEnum($field['ID']);
                    }

                    (new CUserTypeEntity)->Delete($field['ID']);
                    $this->log("UF {$code} удалено (ID {$field['ID']})");
                }
            }
        } catch (\Throwable $e) {
            $message = "Ошибка при удалении UF: " . $e->getMessage();
            $GLOBALS["APPLICATION"]->ThrowException($message);
            $this->log($message);
            return false;
        }

        return true;
    }

    private function removeSmartProcess($typeId)
    {
        $this->log("Удаление CП...");

        if ($typeId) {
            // удалить тип
            $del = TypeTable::delete($typeId);
            if ($del->isSuccess()) {
                $this->log('Тип SMART_NOTIFY удалён.');
            } else {
                $this->log('Ошибка удаления типа: ' . implode(', ', $del->getErrorMessages()));
                return;
            }
        }
        else{
            $this->log('Тип не найден');
            return true;
        }

        return true;
    }

}
