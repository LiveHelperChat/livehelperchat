<?php

class erLhcoreClassRestAPIUserValidator
{
    public static function validateUser(erLhcoreClassModelUser $userData, $params = [])
    {
        $definition = array (
            'password' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'email' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'validate_email'
            ),
            'name' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'surname' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'chat_nickname' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'username' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'disabled' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'hide_online' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'invisible_mode' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'rec_per_req' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'always_on' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'auto_accept' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'exclude_autoasign' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'job_title' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'time_zone' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            ),
            'user_groups' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int',
                null,
                FILTER_REQUIRE_ARRAY
            ),
            'departments' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int',
                null,
                FILTER_REQUIRE_ARRAY
            ),
            'departments_read' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int',
                null,
                FILTER_REQUIRE_ARRAY
            ),
            'department_groups' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int',
                null,
                FILTER_REQUIRE_ARRAY
            ),
            'attr_int_1' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int'
            ),
            'force_logout' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 0, 'max_range' => 1)
            ),
            'all_departments' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            ),
            'attr_int_2' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int'
            ),
            'attr_int_3' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int'
            ),
            'max_active_chats' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int'
            ),
            'skype' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
            )
        );

        $form = new erLhcoreClassInputForm(INPUT_GET, $definition, null, $params['payload_data']);

        $Errors = array();

        if ($userData->id == null) {

            if ( !$form->hasValidData( 'username' ) || $form->username == '') {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','Please enter a username');
            } else {

                $userData->username = $form->username;

                if (erLhcoreClassModelUser::userExists($userData->username) === true) {
                    $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','User exists');
                }
            }

            if ( $form->hasValidData( 'password' )) {
                $userData->password_temp_1 = $form->password;
             }

            if ( !$form->hasValidData( 'password' ) || $form->password == '') {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','Password missing');
            } else {
                $userData->setPassword($form->password);
                $userData->password_front = $form->password;
            }

        } else {
            if ((isset($params['can_edit_groups']) && $params['can_edit_groups'] == true) || !isset($params['can_edit_groups'])) {

                if ($form->hasValidData('username'))
                {
                    if ($form->username == '') {
                        $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator', 'Please enter a username');
                    } else {

                        if ($form->username != $userData->username) {

                            $userData->username = $form->username;

                            if (erLhcoreClassModelUser::userExists($userData->username) === true) {
                                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator', 'User exists');
                            }
                        }
                    }
                }

                if ($form->hasInputField('password') && $form->hasValidData('password')) {
                    $userData->password_temp_1 = $form->password;
                }

                if ($form->hasInputField('password') && $form->hasValidData('password') && $form->password != '') {
                    $userData->setPassword($form->password);
                    $userData->password_front = $form->password;
                }

            }
        }

        erLhcoreClassUserValidator::validatePassword($userData, $Errors);

        if ( $form->hasValidData( 'chat_nickname' )) {
            $userData->chat_nickname = $form->chat_nickname;
        }

        if ( $form->hasValidData( 'attr_int_1' )) {
            $userData->attr_int_1 = $form->attr_int_1;
        }

        if ( $form->hasValidData( 'max_active_chats' )) {
            $userData->max_active_chats = $form->max_active_chats;
        }

        if ( $form->hasValidData( 'attr_int_2' )) {
            $userData->attr_int_2 = $form->attr_int_2;
        }

        if ( $form->hasValidData( 'attr_int_3' )) {
            $userData->attr_int_3 = $form->attr_int_3;
        }

        if ( $form->hasValidData( 'force_logout' )) {
            $userData->force_logout = $form->force_logout;
        }

        if ( !$form->hasValidData( 'email' ) ) {
            if ($userData->id == null) {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','Wrong email address');
            }
        } else {
            $userData->email = $form->email;
        }

        if ( !$form->hasValidData( 'name' ) || $form->name == '' ) {
            if ($userData->id == null) {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','Please enter a name');
            }
        } else {
            if ($form->hasValidData( 'name' )) {
                $userData->name = $form->name;
            }
        }

        if ( $form->hasValidData( 'surname' )) {
            $userData->surname = $form->surname;
        }

        if ( $form->hasValidData( 'job_title' )) {
            $userData->job_title = $form->job_title;
        }

        if ( $form->hasValidData( 'time_zone' )) {
            $userData->time_zone = $form->time_zone;
        }

        if ( $form->hasValidData( 'skype' )) {
            $userData->skype = $form->skype;
        }

        if ( $form->hasValidData( 'hide_online' )) {
            $userData->hide_online = $form->hide_online == true ? 1 : 0;
        }

        if ( $form->hasValidData( 'all_departments' )) {
            $userData->all_departments = $form->all_departments == true ? 1 : 0;
            if (!$form->hasValidData('departments') || !$form->hasValidData('departments_read')) {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','In order to assign user all departments you have to provide  `departments` and `departments_read` argument.');
            }
        }

        if ( $form->hasValidData( 'auto_accept' ) && $form->auto_accept == true )	{
            $userData->auto_accept = $form->auto_accept == true ? 1 : 0;
        }

        if ( $form->hasValidData( 'invisible_mode' ) ) {
            $userData->invisible_mode = $form->invisible_mode == true ? 1 : 0;
        }

        if ( $form->hasValidData( 'always_on' ) && $form->always_on == true ) {
            $userData->always_on = $form->always_on == true ? 1 : 0;
        }

        if ( $form->hasValidData( 'exclude_autoasign' )) {
            $userData->exclude_autoasign = $form->exclude_autoasign == true ? 1 : 0;;
        }

        if ( $form->hasValidData( 'rec_per_req' ) && $form->rec_per_req == true ) {
            $userData->rec_per_req = $form->rec_per_req == true ? 1 : 0;
        }

        if ((isset($params['can_edit_groups']) && $params['can_edit_groups'] == true) || !isset($params['can_edit_groups'])) {

            if ( $form->hasValidData( 'disabled' )) {
                $userData->disabled = $form->disabled == true ? 1 : 0;
            }

            if ( $form->hasValidData( 'user_groups' ) ) {

                if ($params['groups_can_edit'] === true) {
                    $userData->user_groups_id = $form->user_groups;

                    $groupsRequired = erLhcoreClassModelGroup::getList(array('filter' => array('required' => 1)));

                    if (!empty($groupsRequired)) {
                        $diff = array_diff(array_keys($groupsRequired), $userData->user_groups_id);

                        if (count($diff) == count($groupsRequired)) {
                            $Errors['group_required'] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','You have to choose one of required groups!');
                        }
                    }

                } else {

                    $groupsMustChecked = array_intersect($userData->user_groups_id,$params['groups_can_read']);

                    $unknownGroups = array_diff($form->user_groups, $params['groups_can_edit']);

                    if (empty($unknownGroups)) {
                        $userData->user_groups_id = $form->user_groups;
                        foreach ($groupsMustChecked as $groupAdd) {
                            $userData->user_groups_id[] = $groupAdd;
                        }

                        if (!empty($params['groups_can_edit'])) {
                            $groupsRequired = erLhcoreClassModelGroup::getList(array('filterin' => array('id' => $params['groups_can_edit']), 'filter' => array('required' => 1)));

                            if (!empty($groupsRequired)) {
                                $diff = array_diff(array_keys($groupsRequired), $userData->user_groups_id);

                                if (count($diff) == count($groupsRequired)) {
                                    $Errors['group_required'] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','You have to choose one of required groups!');
                                }
                            }
                        }

                    } else {
                        $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','You are trying to assign group which are not known!');
                    }
                }

            } else {
                if ($userData->id == null) {
                    $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','Please choose a default user group');
                }
            }
        }

        if ($form->hasInputField('department_groups') && $form->hasValidData('department_groups')) {
            $userData->department_groups = $form->department_groups;
        }

        if ($userData->id == null)
        {
            $userData->pswd_updated = time();
        }

        if ($form->hasInputField('departments') && $form->hasValidData('departments'))
        {
            $globalDepartament = array();

            if ($userData->all_departments == 1) {
                $globalDepartament[] = 0;
            }

            if ($form->hasInputField('departments') && $form->hasValidData('departments')) {
                $globalDepartament = array_merge($form->departments, $globalDepartament);
            }

            $userData->departments_ids_read_array = [];

            if ($form->hasInputField('departments_read') && $form->hasValidData('departments_read')) {
                $globalDepartament = array_merge($form->departments_read, $globalDepartament);
                $userData->departments_ids_read_array = $form->departments_read;
            }

            $globalDepartament = array_unique($globalDepartament);

            $userData->departments_ids = implode(',', $globalDepartament);
            $userData->departments_ids_array = $globalDepartament;
        }

        // Photo is stored only after the user is saved, so it has to be verified in advance
        if (!empty($params['payload_data']['image']) && self::getPhotoExtension($params['payload_data']['image']) === null) {
            $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','Photo has to be a base64 encoded JPEG or PNG image!');
        }

        return $Errors;
    }

    /**
     * `lhuser` permissions required to change own account attributes.
     * Same as in `modules/lhuser/account.php` and `erLhcoreClassUserValidator::validateAccount`
     */
    private static $ownAccountPermissions = array(
        'username' => 'change_core_attributes',
        'email' => 'change_core_attributes',
        'password' => 'change_password',
        'name' => 'change_name_surname',
        'surname' => 'change_name_surname',
        'chat_nickname' => 'change_chat_nickname',
        'job_title' => 'change_job_title',
        'invisible_mode' => 'changevisibility',
        'rec_per_req' => 'receivepermissionrequest',
        'skype' => 'changeskypenick',
        'auto_accept' => 'allowtochoosependingmode',
        'max_active_chats' => 'allowtochoosependingmode',
        'exclude_autoasign' => 'allowtochoosependingmode',
    );

    /**
     * Present attributes and assignments of the user. Has to be called before `validateUser` as it modifies the user.
     */
    public static function getPreviousState(erLhcoreClassModelUser $user)
    {
        if ($user->id == null) {
            return array('attributes' => array(), 'all_departments' => false, 'departments' => array(), 'departments_read' => array(), 'department_groups' => array(), 'user_groups' => array());
        }

        $attributes = array();
        foreach (self::$ownAccountPermissions as $attribute => $permission) {
            $attributes[$attribute] = $user->{$attribute};
        }

        $disabled = $user->disabled == 1;

        return array(
            'attributes' => $attributes,
            'all_departments' => $user->all_departments == 1,
            'departments' => erLhcoreClassUserDep::getUserDepartamentsIndividual($user->id, false, $disabled),
            'departments_read' => erLhcoreClassUserDep::getUserDepartamentsIndividual($user->id, true, $disabled),
            'department_groups' => erLhcoreClassModelDepartamentGroupUser::getUserGroupsIds($user->id, false, $disabled),
            'user_groups' => $user->user_groups_id
        );
    }

    /**
     * Checks that API user is allowed to do the changes `validateUser` has set to the user.
     * Same permissions as in `modules/lhuser/account.php`, `modules/lhuser/edit.php` and `modules/lhuser/newdepartment.php`
     *
     * Final values are compared with the previous ones, so it does not matter how the change was requested
     * and sending back the present values is not refused.
     */
    public static function validateChangesPermissions(erLhcoreClassModelUser $user, $previous, $payload = array())
    {
        $Errors = array();

        $can = function ($function) {
            return erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', $function);
        };

        // Invalid values become 0, department 0 means all departments
        $ids = function ($items) {
            return array_unique(array_map(function ($item) { return is_scalar($item) ? (int)$item : 0; }, (array)$items));
        };

        $changed = function ($before, $after) {
            return array_merge(array_diff($before, $after), array_diff($after, $before));
        };

        $apiUserId = erLhcoreClassRestAPIHandler::getUserId();
        $isSelf = $user->id != null && $user->id == $apiUserId;

        // New user or an operator who can edit other users
        $isEditor = $user->id == null || $can('edituser');

        // Own account attributes
        if (!$isEditor) {
            foreach (self::$ownAccountPermissions as $attribute => $permission) {
                if ((string)$user->{$attribute} !== (string)$previous['attributes'][$attribute] && !$can($permission)) {
                    $Errors[] = 'You do not have permission to change `' . $attribute . '`. `lhuser`, `' . $permission . '` is required.';
                }
            }

            // Photo is processed only after the user is saved
            if (!empty($payload['image']) && !$can('changephoto')) {
                $Errors[] = 'You do not have permission to change `image`. `lhuser`, `changephoto` is required.';
            }
        }

        $departments = isset($user->departments_ids_array) ? $ids($user->departments_ids_array) : null;

        // All departments
        $allDepartments = $user->all_departments == 1 || ($departments !== null && in_array(0, $departments, true));

        if ($allDepartments !== $previous['all_departments'] &&
            !($isSelf && $can('editdepartaments') && $can('self_all_departments')) &&
            !($isEditor && $can('edit_all_departments'))
        ) {
            $Errors[] = 'You do not have permission to change all departments option. ' . ($isSelf ? '`lhuser`, `editdepartaments` and `lhuser`, `self_all_departments` are required.' : '`lhuser`, `edit_all_departments` is required.');
        }

        // Individual departments
        if ($departments !== null) {
            $read = $ids($user->departments_ids_read_array);

            $changedDepartments = array_diff(array_merge(
                $changed($ids($previous['departments']), array_diff($departments, $read)),
                $changed($ids($previous['departments_read']), $read)
            ), array(0, -1));

            if (!empty($changedDepartments) &&
                !($isSelf && $can('editdepartaments')) &&
                !($isEditor && $can('assign_all_department_individual')) &&
                !($isEditor && $can('assign_to_own_department_individual') && empty(array_diff($changedDepartments, $ids(array_merge(
                    erLhcoreClassUserDep::getUserDepartamentsIndividual($apiUserId),
                    erLhcoreClassUserDep::getUserDepartamentsIndividual($apiUserId, true)
                )))))
            ) {
                $Errors[] = 'You do not have permission to change these departments. ' . ($isSelf ? '`lhuser`, `editdepartaments` is required.' : '`lhuser`, `assign_all_department_individual` is required or `lhuser`, `assign_to_own_department_individual` and to be assigned to them.');
            }
        }

        // Departments groups
        if (isset($user->department_groups)) {
            $changedGroups = $changed($ids($previous['department_groups']), $ids($user->department_groups));

            if (!empty($changedGroups) &&
                !($isSelf && $can('editdepartaments')) &&
                !($isEditor && $can('assign_all_department_group')) &&
                !($isEditor && $can('assign_to_own_department_group') && empty(array_diff($changedGroups, $ids(array_merge(
                    erLhcoreClassModelDepartamentGroupUser::getUserGroupsIds($apiUserId),
                    erLhcoreClassModelDepartamentGroupUser::getUserGroupsIds($apiUserId, true)
                )))))
            ) {
                $Errors[] = 'You do not have permission to change these departments groups. ' . ($isSelf ? '`lhuser`, `editdepartaments` is required.' : '`lhuser`, `assign_all_department_group` is required or `lhuser`, `assign_to_own_department_group` and to be assigned to them.');
            }
        }

        // User groups can not be changed from own account, only as a user editor
        if (!$isEditor && !empty($changed($ids($previous['user_groups']), $ids($user->user_groups_id)))) {
            $Errors[] = 'You do not have permission to change user groups. `lhuser`, `edituser` is required.';
        }

        return $Errors;
    }

    /**
     * Returns file extension of base64 encoded photo or null if it is not a supported image
     */
    private static function getPhotoExtension($image)
    {
        if (!is_string($image)) {
            return null;
        }

        $imagesize = @getimagesizefromstring(base64_decode($image));

        $extensionMimetype = array(
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png'
        );

        return isset($imagesize['mime'], $extensionMimetype[$imagesize['mime']]) ? $extensionMimetype[$imagesize['mime']] : null;
    }

    public static function validateOperatorPhotoPayload(& $userData, $params = array()) {
        $Errors = false;

        if (isset($params["payload"]['image']) && !empty($params["payload"]['image'])) {

            $extension = self::getPhotoExtension($params["payload"]['image']);

            if ($extension === null) {
                return array(erTranslationClassLhTranslation::getInstance()->getTranslation('user/validator','Photo has to be a base64 encoded JPEG or PNG image!'));
            }

            $imgDataItem = base64_decode($params["payload"]['image']);

            $dir = 'var/tmpfiles/';
            $fileName = 'data' . '.' . $extension;

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('theme.temppath',array('dir' => & $dir));

            erLhcoreClassFileUpload::mkdirRecursive( $dir );

            $imgPath = $dir . $fileName;
            file_put_contents($imgPath, $imgDataItem);

            if (erLhcoreClassImageConverter::isPhotoLocal($imgPath)) {

                $Errors = array();

                $path = isset($params['path']) ? $params['path'] : 'var/userphoto/';

                $dir = $path . date('Y') . 'y/' . date('m') . '/' . date('d') .'/' . $userData->id . '/';

                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.edit.photo_path',array('dir' => & $dir, 'storage_id' => $userData->id));

                erLhcoreClassFileUpload::mkdirRecursive( $dir );

                $fileName = erLhcoreClassSearchHandler::moveLocalFile($imgPath, $dir . '/','.' );

                if ( !empty($file["errors"]) ) {
                    foreach ($file["errors"] as $err) {
                        $Errors[] = $err;
                    }
                } else {
                    $userData->removeFile();
                    $userData->filename	= $fileName;
                    $userData->filepath	= $dir;

                    $response = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.edit.photo_resize_150', array('mime_type' => $extension, 'user' => $userData));

                    if ($response === false) {
                        erLhcoreClassImageConverter::getInstance()->converter->transform( 'photow_150', $userData->file_path_server, $userData->file_path_server);
                        chmod($userData->file_path_server, 0644);
                    }
                }
            } else {
                unlink($imgPath);
            }
        }

        return $Errors;
    }


    public static function formatAPI(erLhcoreClassModelUser $user)
    {
        return get_object_vars($user);
    }
}

?>
