<?php

namespace console\controllers;

use backend\models\AlertsSchedule;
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
        $processed = AlertsSchedule::processDue($this->limit, $this->retry);
        $this->stdout("Processed {$processed} scheduled alert(s).\n");
        return ExitCode::OK;
    }
}
