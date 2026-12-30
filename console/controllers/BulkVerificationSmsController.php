<?php

namespace console\controllers;

use backend\models\BulkVerificationSender;
use yii\console\Controller;
use yii\console\ExitCode;

class BulkVerificationSmsController extends Controller
{
    public function actionProcess($limit = 10, $dryRun = 1)
    {
        $result = BulkVerificationSender::processDue($limit, (bool)$dryRun);
        $this->stdout(json_encode($result) . PHP_EOL);
        return ExitCode::OK;
    }
}
