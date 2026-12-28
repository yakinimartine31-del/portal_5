<?php

namespace backend\models;

use yii\base\Model;
use yii\data\ActiveDataProvider;
use backend\models\Complaints;

/**
 * ComplaintsSearch represents the model behind the search form of `backend\models\Complaints`.
 */
class ComplaintsSearch extends Complaints
{
    public $date1;
    public $date2;
    public $sorted_from_date;
    public $sorted_to_date;
    public $full_name;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'category'], 'integer'],
            [[
                'date_time','date1','date2',
                'sorted_from_date','sorted_to_date',
                'zssf_number', 'subject', 'message',
                'photo_file', 'email_address', 'phone_number', 'status_type', 'full_name'
            ], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }

    private function applyCommonFilters($query)
    {
        $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
            ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
            ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
            ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
            ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
            ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
            ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name]);

        $this->applyStatusFilter($query);

        $isPending = ($this->status_type == '1' || $this->status_type === 'Pending');
        if ($isPending && (empty($this->date1) || $this->date1 < '2026-04-01')) {
            $this->date1 = '2026-04-01';
        }

        if (!empty($this->date1) && !empty($this->date2)) {
            $query->andWhere(['between', 'date(sys_complaints.date_time)', $this->date1, $this->date2]);
        } elseif (!empty($this->date1)) {
            $query->andWhere(['>=', 'date(sys_complaints.date_time)', $this->date1]);
        } elseif (!empty($this->date2)) {
            $query->andWhere(['<=', 'date(sys_complaints.date_time)', $this->date2]);
        }

        if ($this->status_type === 'Sorted') {
            if (!empty($this->sorted_from_date)) {
                $query->andFilterWhere(['>=', 'sys_complaints.respond_date', $this->sorted_from_date . ' 00:00:00']);
            }
            if (!empty($this->sorted_to_date)) {
                $query->andFilterWhere(['<=', 'sys_complaints.respond_date', $this->sorted_to_date . ' 23:59:59']);
            }
        }
    }

    /**
     * Helper method to apply status filter correctly
     */
    private function applyStatusFilter($query)
    {
        if (empty($this->status_type)) {
            return;
        }

        if ($this->status_type == '1' || $this->status_type === 'Pending') {
            $query->andWhere(['AND',
                ['OR',
                    ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                    ['sys_complaints.status_type' => '']
                ],
                ['sys_complaints.response_by' => null]
            ]);
        } elseif ($this->status_type == '0' || $this->status_type === 'Sorted') {
            $query->andWhere(['AND',
                ['OR',
                    ['IN', 'sys_complaints.status_type', ['0', 'Sorted']],
                    ['NOT', ['sys_complaints.response_by' => null]]
                ],
                ['NOT', ['sys_complaints.response_by' => null]]
            ]);
        } else {
            $query->andFilterWhere(['like', 'sys_complaints.status_type', $this->status_type]);
        }
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     *
     * @return ActiveDataProvider
     */
    public function search($params)
    {
        if (\Yii::$app->user->can('manageAllComplaints')){
            $query = Complaints::find()->joinWith(['member0']);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;
        }
        elseif (\Yii::$app->user->can('manageBenefit')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>2]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;

        }
        elseif (\Yii::$app->user->can('manageContribution')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>3]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;

        }
        elseif (\Yii::$app->user->can('manageInvestment')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>6]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;

        }
        elseif (\Yii::$app->user->can('manageMobileApp')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>4]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;

        }
        elseif (\Yii::$app->user->can('manageRegistration')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>1]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;

        }
        elseif (\Yii::$app->user->can('manageSuggestion')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>5]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;

        }
        else{
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>0]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);

            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $this->applyCommonFilters($query);

            return $dataProvider;
        }
    }

    /**
     * Search for today's complaints
     */
    public function searchToday($params)
    {
        if (\Yii::$app->user->can('manageAllComplaints')){
            $query = Complaints::find()->joinWith(['member0']);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;
        }
        elseif (\Yii::$app->user->can('manageBenefit')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>2]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;

        }  elseif (\Yii::$app->user->can('manageContribution')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>3]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;

        }  elseif (\Yii::$app->user->can('manageInvestment')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>6]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;
        }  elseif (\Yii::$app->user->can('manageMobileApp')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>4]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;
        }  elseif (\Yii::$app->user->can('manageRegistration')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>1]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;
        }  elseif (\Yii::$app->user->can('manageSuggestion')){
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>5]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;
        }
        else{
            $query = Complaints::find()->joinWith(['member0'])->where(['category'=>0]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(sys_complaints.date_time)', date('Y-m-d')]);

            // ✅ FIXED: Apply correct status filter
            $this->applyStatusFilter($query);

            return $dataProvider;
        }

    }
    
    public function searchSorted($params)
    {
        $sortedCondition = ['AND',
            ['OR',
                ['IN', 'status_type', ['0', 0, 'Sorted']],
                ['NOT', ['sys_complaints.response_by' => null]]
            ],
            ['NOT', ['sys_complaints.response_by' => null]]
        ];

        if (\Yii::$app->user->can('manageAllComplaints')){
            $query = Complaints::find()->joinWith(['member0'])->where($sortedCondition);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }
        elseif (\Yii::$app->user->can('manageBenefit')){
            $query = Complaints::find()->joinWith(['member0'])->where($sortedCondition)->andWhere(['category' => 2]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;

        }  
        elseif (\Yii::$app->user->can('manageContribution')){
            $query = Complaints::find()->joinWith(['member0'])->where($sortedCondition)->andWhere(['category' => 3]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;

        }  
        elseif (\Yii::$app->user->can('manageInvestment')){
            $query = Complaints::find()->joinWith(['member0'])->where($sortedCondition)->andWhere(['category' => 6]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }  
        elseif (\Yii::$app->user->can('manageMobileApp')){
            $query = Complaints::find()->joinWith(['member0'])->where($sortedCondition)->andWhere(['category' => 4]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }  
        elseif (\Yii::$app->user->can('manageRegistration')){
            $query = Complaints::find()->joinWith(['member0'])->where($sortedCondition)->andWhere(['category' => 1]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }  
        elseif (\Yii::$app->user->can('manageSuggestion')){
            $query = Complaints::find()->joinWith(['member0'])->where($sortedCondition)->andWhere(['category' => 5]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }
        else{
            $query = Complaints::find()
                ->where(['AND',
                    ['OR', ['category' => 0], ['category' => null]],
                    ['IN', 'status_type', ['0', 0, 'Sorted']],
                    ['NOT', ['sys_complaints.response_by' => null]]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }
    }
    
    public function searchPending($params)
    {
        if (\Yii::$app->user->can('manageAllComplaints')){
            // ✅ FIXED: Show complaints that are TRULY Pending
            // Condition 1: status_type in pending values OR null/empty
            // Condition 2: AND response_by MUST be null (not responded to)
            $query = Complaints::find()
                ->where(['AND',
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null] // ✅ MUST have no response_by
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }
        elseif (\Yii::$app->user->can('manageBenefit')){
            $query = Complaints::find()
                ->where(['AND',
                    ['category' => 2],
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;

        }  
        elseif (\Yii::$app->user->can('manageContribution')){
            $query = Complaints::find()
                ->where(['AND',
                    ['category' => 3],
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;

        }  
        elseif (\Yii::$app->user->can('manageInvestment')){
            $query = Complaints::find()
                ->where(['AND',
                    ['category' => 6],
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }  
        elseif (\Yii::$app->user->can('manageMobileApp')){
            $query = Complaints::find()
                ->where(['AND',
                    ['category' => 4],
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }  
        elseif (\Yii::$app->user->can('manageRegistration')){
            $query = Complaints::find()
                ->where(['AND',
                    ['category' => 1],
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }  
        elseif (\Yii::$app->user->can('manageSuggestion')){
            $query = Complaints::find()
                ->where(['AND',
                    ['category' => 5],
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }
        else{
            $query = Complaints::find()
                ->where(['AND',
                    ['OR', ['category' => 0], ['category' => null]],
                    ['OR',
                        ['IN', 'sys_complaints.status_type', ['1', 1, 'Pending', null, '']],
                        ['sys_complaints.status_type' => '']
                    ],
                    ['sys_complaints.response_by' => null]
                ]);

            $dataProvider = new ActiveDataProvider([
                'query' => $query,
                'pagination' => ['pageSize' => 250],
                'sort' => [
                    'defaultOrder' => ['id' => SORT_DESC],
                    'attributes' => [
                        'id' => ['asc' => ['sys_complaints.id' => SORT_ASC], 'desc' => ['sys_complaints.id' => SORT_DESC]],
                        'date_time' => ['asc' => ['sys_complaints.date_time' => SORT_ASC], 'desc' => ['sys_complaints.date_time' => SORT_DESC]],
                        'zssf_number' => ['asc' => ['sys_complaints.zssf_number' => SORT_ASC], 'desc' => ['sys_complaints.zssf_number' => SORT_DESC]],
                        'subject' => ['asc' => ['sys_complaints.subject' => SORT_ASC], 'desc' => ['sys_complaints.subject' => SORT_DESC]],
                        'category' => ['asc' => ['sys_complaints.category' => SORT_ASC], 'desc' => ['sys_complaints.category' => SORT_DESC]],
                        'message' => ['asc' => ['sys_complaints.message' => SORT_ASC], 'desc' => ['sys_complaints.message' => SORT_DESC]],
                        'respond_date' => ['asc' => ['sys_complaints.respond_date' => SORT_ASC], 'desc' => ['sys_complaints.respond_date' => SORT_DESC]],
                        'status_type' => ['asc' => ['sys_complaints.status_type' => SORT_ASC], 'desc' => ['sys_complaints.status_type' => SORT_DESC]],
                        'full_name' => [
                            'asc' => ['sys_zssf_members.full_names' => SORT_ASC],
                            'desc' => ['sys_zssf_members.full_names' => SORT_DESC],
                        ],
                    ],
                ]
            ]);
            $this->load($params);

            if (!$this->validate()) {
                return $dataProvider;
            }

            $query->andFilterWhere([
                'sys_complaints.id' => $this->id,
                'sys_complaints.date_time' => $this->date_time,
                'sys_complaints.category' => $this->category,
            ]);

            $query->andFilterWhere(['like', 'sys_complaints.zssf_number', $this->zssf_number])
                ->andFilterWhere(['like', 'sys_complaints.subject', $this->subject])
                ->andFilterWhere(['like', 'sys_complaints.message', $this->message])
                ->andFilterWhere(['like', 'sys_complaints.photo_file', $this->photo_file])
                ->andFilterWhere(['like', 'sys_complaints.email_address', $this->email_address])
                ->andFilterWhere(['like', 'sys_complaints.phone_number', $this->phone_number])
                ->andFilterWhere(['like', 'sys_zssf_members.full_names', $this->full_name])
                ->andFilterWhere(['=','date(date_time)', $this->date_time]);

            return $dataProvider;
        }
    }

} 