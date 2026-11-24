<?php

namespace backend\models\searchs;

use izyue\admin\models\Log as LogModel;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * 操作日志查询，支持按普通操作账号及登录失败提交的账号名查找。
 */
class AdminLogSearch extends \izyue\admin\models\searchs\Log
{
    public function search($params)
    {
        $query = LogModel::find()->joinWith(['admin' => function ($query) {
            $userModel = new $this->userClassName();
            $query->from($userModel::tableName() . ' admin');
        }])->from(LogModel::tableName() . ' log');

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
        ]);
        $dataProvider->getSort()->defaultOrder = ['created_at' => SORT_DESC];

        if (!($this->load($params) && $this->validate())) {
            return $dataProvider;
        }

        $query->andFilterWhere(['like', 'lower(log.route)', strtolower((string)$this->route)])
            ->andFilterWhere(['like', 'lower(log.admin_email)', strtolower((string)$this->admin_email)])
            ->andFilterWhere(['like', 'lower(log.ip)', strtolower((string)$this->ip)])
            ->andFilterWhere(['like', 'lower(log.url)', strtolower((string)$this->url)]);

        $account = trim((string)$this->admin);
        if ($account !== '') {
            $query->andWhere([
                'or',
                ['like', 'lower(admin.username)', strtolower($account)],
                ['like', 'lower(log.posts)', strtolower('"username":"' . $account . '"')],
            ]);
        }

        return $dataProvider;
    }

    public function scenarios()
    {
        return Model::scenarios();
    }
}
