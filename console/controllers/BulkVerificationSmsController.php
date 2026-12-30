<?php

namespace console\controllers;

use yii\console\Controller;
use yii\console\ExitCode;

class BulkVerificationSmsController extends Controller
{
    public function actionProcess()
    {
        $this->stderr(
            "Local bulk SMS processing is disabled. "
            . "The bulk SMS API receives and manages the schedule.\n"
        );
        return ExitCode::OK;
    }
}
