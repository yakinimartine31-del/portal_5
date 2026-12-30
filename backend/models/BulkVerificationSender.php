<?php

namespace backend\models;

class BulkVerificationSender
{
    public static function processDue($limit = 10, $dryRun = true)
    {
        return [
            'sent' => 0,
            'skipped' => 0,
            'message' => 'Local cron processing is disabled; bulk SMS scheduling is API-managed',
        ];
    }
}
