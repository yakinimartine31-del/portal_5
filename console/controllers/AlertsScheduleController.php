<?php

namespace console\controllers;

use yii\console\Controller;
use yii\console\ExitCode;

class AlertsScheduleController extends Controller
{
    public function actionProcess()
    {
        $this->stderr(
            "Local scheduled SMS processing is disabled. "
            . "The bulk SMS API receives and manages the schedule.\n"
        );
        return ExitCode::OK;
    }
}
