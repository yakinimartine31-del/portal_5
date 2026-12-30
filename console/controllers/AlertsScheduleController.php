<?php

namespace console\controllers;

use backend\models\AlertsSchedule;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

class AlertsScheduleController extends Controller
{
    public $limit = 50;
    public $retry = false;

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['limit', 'retry']);
    }

    public function actionProcess()
    {
        if ($this->retry) {
            Yii::$app->db->createCommand()
                ->update(AlertsSchedule::tableName(), ['status' => 'Pending'], ['status' => 'Failed'])
                ->execute();
        }

        $now = date('Y-m-d H:i:s');
        $items = AlertsSchedule::find()
            ->where(['status' => 'Pending'])
            ->andWhere(['not', ['schedule_date' => null]])
            ->andWhere(['<=', 'schedule_date', $now])
            ->orderBy(['id' => SORT_ASC])
            ->limit((int)$this->limit)
            ->all();

        $processed = 0;
        foreach ($items as $item) {
            $locked = Yii::$app->db->createCommand()
                ->update(
                    AlertsSchedule::tableName(),
                    ['status' => 'Processing', 'updated_at' => $now],
                    ['id' => $item->id, 'status' => 'Pending']
                )
                ->execute();
            if (!$locked) {
                continue;
            }

            try {
                $ok = $this->processItem($item);
                $item->status = $ok ? 'Done' : 'Failed';
                $item->updated_at = date('Y-m-d H:i:s');
                $item->save(false, ['status', 'updated_at']);
                $processed++;
            } catch (\Exception $e) {
                $item->status = 'Failed';
                $item->updated_at = date('Y-m-d H:i:s');
                $item->save(false, ['status', 'updated_at']);
                Yii::error($e->getMessage(), __METHOD__);
            }
        }

        $this->stdout("Processed {$processed} scheduled alert(s).\n");
        return ExitCode::OK;
    }

    protected function processItem(AlertsSchedule $item)
    {
        if ((int)$item->msg_category_id !== 3) {
            Yii::error('No processor for AlertsSchedule #' . $item->id . ' category ' . $item->msg_category_id, __METHOD__);
            return false;
        }

        $url = 'https://mobile.zssf.or.tz/api2/public/index.php/pensioner-bulk-verification/';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['send_date' => $item->schedule_date]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false || $curlError) {
            Yii::error('AlertsSchedule #' . $item->id . ' curl error: ' . $curlError, __METHOD__);
            return false;
        }

        $decoded = json_decode($response, true);
        if (is_array($decoded) && isset($decoded['status']) && (string)$decoded['status'] === '200') {
            return true;
        }

        Yii::error('AlertsSchedule #' . $item->id . ' unexpected response: ' . $response, __METHOD__);
        return false;
    }
}
