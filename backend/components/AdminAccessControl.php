<?php

namespace backend\components;

use izyue\admin\components\AccessControl;

final class AdminAccessControl extends AccessControl
{
    public function afterAction($action, $result)
    {
        if ($action->getUniqueId() === 'forum/user/save-ai-provider') {
            // The action writes a dedicated audit event without the request body.
            return $result;
        }

        return parent::afterAction($action, $result);
    }
}
