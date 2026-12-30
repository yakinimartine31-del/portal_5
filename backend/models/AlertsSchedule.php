<?php

namespace backend\models;

use frontend\models\SubscriptionTypes;
use Yii;
use yii\helpers\ArrayHelper;

/**
 * This is the model class for table "alerts".
 *
 * @property int $id
 * @property string|null $subject
 * @property string|null $message
 * @property string|null $message_type
 * @property int|null $uid
 * @property string|null $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $msg_category_id
 * @property string|null $schedule_date
 */
class AlertsSchedule extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'alerts_schedule';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['subject', 'message'], 'string'],
            [['uid'], 'integer'],
            [['created_at', 'updated_at','message_type','schedule_date'], 'safe'],
            //[['message_type'], 'string', 'max' => 200],
            [['msg_category_id'], 'string', 'max' => 200],
            [['status'], 'string', 'max' => 10],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'subject' => 'Subject',
            'message' => 'Message',
            'message_type' => 'Message Type',
            'uid' => 'Uid',
            'msg_category' => 'Message category',
            'status' => 'Status',
            'created_at' => 'Created At',
            'updated_at' => 'Updated At',
        ];
    }

    public static function getAllType()
    {

        return ArrayHelper::map(SubscriptionTypes::find()->all(),'type_name','type_name');
    }

    public static function processDue($limit = 50, $retry = false)
    {
        if ($retry) {
            Yii::$app->db->createCommand()
                ->update(self::tableName(), ['status' => 'Pending'], ['status' => 'Failed'])
                ->execute();
        }

        $now = date('Y-m-d H:i:s');
        $items = self::find()
            ->where(['status' => 'Pending'])
            ->andWhere(['not', ['schedule_date' => null]])
            ->andWhere(['<=', 'schedule_date', $now])
            ->orderBy(['id' => SORT_ASC])
            ->limit((int)$limit)
            ->all();

        $processed = 0;
        foreach ($items as $item) {
            $locked = Yii::$app->db->createCommand()
                ->update(
                    self::tableName(),
                    ['status' => 'Processing', 'updated_at' => $now],
                    ['id' => $item->id, 'status' => 'Pending']
                )
                ->execute();
            if (!$locked) {
                continue;
            }

            try {
                $ok = self::sendDueItem($item);
                $status = $ok ? 'Done' : 'Failed';
            } catch (\Throwable $e) {
                $status = 'Failed';
                Yii::error($e->getMessage(), __METHOD__);
            }

            Yii::$app->db->createCommand()
                ->update(
                    self::tableName(),
                    ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')],
                    ['id' => $item->id]
                )
                ->execute();
            $processed++;
        }

        return $processed;
    }

    protected static function sendDueItem(self $item)
    {
        if ((int)$item->msg_category_id !== 3) {
            Yii::error('No processor for AlertsSchedule #' . $item->id . ' category ' . $item->msg_category_id, __METHOD__);
            return false;
        }

        $url = 'https://mobile.zssf.or.tz/api2/public/index.php/pensioner-bulk-verification/';
        $body = json_encode(['send_date' => $item->schedule_date]);

        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            $response = curl_exec($ch);
            $error = curl_error($ch);
            curl_close($ch);

            if ($response === false || $error) {
                Yii::error('AlertsSchedule #' . $item->id . ' curl error: ' . $error, __METHOD__);
                return false;
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\n",
                    'content' => $body,
                    'timeout' => 30,
                    'ignore_errors' => true,
                ],
                'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
            ]);
            $response = @file_get_contents($url, false, $context);
            if ($response === false) {
                $lastError = error_get_last();
                Yii::error(
                    'AlertsSchedule #' . $item->id . ' file_get_contents failed: ' . ($lastError['message'] ?? 'unknown'),
                    __METHOD__
                );
                return false;
            }
        }

        $decoded = json_decode($response, true);
        if (is_array($decoded) && isset($decoded['status']) && (string)$decoded['status'] === '200') {
            return true;
        }

        Yii::error('AlertsSchedule #' . $item->id . ' unexpected response: ' . $response, __METHOD__);
        return false;
    }
}
