<?php

namespace backend\models;

use Yii;

class BulkVerificationSender
{
    const GATEWAY_URL = 'https://gw.selcommobile.com:8443/bin/send.json';
    const GATEWAY_USER = 'zssf';
    const GATEWAY_PASS = '9LxWuiWNuc';

    public static function processDue($limit = 10, $dryRun = true)
    {
        $lockFile = Yii::getAlias('@runtime') . '/bulk-sms.lock';
        if (!is_dir(dirname($lockFile))) {
            @mkdir(dirname($lockFile), 0775, true);
        }
        $handle = @fopen($lockFile, 'c');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            return ['sent' => 0, 'skipped' => 0, 'message' => 'Another run is in progress'];
        }

        try {
            return self::run($limit, $dryRun);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    protected static function run($limit, $dryRun)
    {
        $limit = max(1, min(200, (int)$limit));
        $db = Yii::$app->db;
        $now = date('Y-m-d H:i:s');

        $schedule = $db->createCommand()
            ->setSql(
                'SELECT id, schedule_date FROM alerts_schedule '
                . 'WHERE msg_category_id = 3 AND status IN ("Pending", "Done", "Processing") '
                . 'AND schedule_date IS NOT NULL AND schedule_date <= :now '
                . 'ORDER BY id ASC LIMIT 1'
            )
            ->bindValue(':now', $now)
            ->queryOne();

        if (!$schedule) {
            return ['sent' => 0, 'skipped' => 0, 'message' => 'No due schedules'];
        }

        $batchCode = $db->createCommand(
            'SELECT batch_code FROM sys_pensioners_verifications_logs '
            . 'WHERE batch_code IS NOT NULL AND batch_code != "" '
            . 'ORDER BY date_time DESC LIMIT 1'
        )->queryScalar();

        if (!$batchCode) {
            return ['sent' => 0, 'skipped' => 0, 'message' => 'No verification batch found'];
        }

        $recipientCount = (int)$db->createCommand()
            ->setSql(
                'SELECT COUNT(*) FROM sys_pensioners_verifications_logs '
                . 'WHERE batch_code = :batch '
                . 'AND pensioner_phone_no IS NOT NULL AND pensioner_phone_no != ""'
            )
            ->bindValue(':batch', $batchCode)
            ->queryScalar();

        if ($recipientCount === 0) {
            $db->createCommand()->update(
                'alerts_schedule',
                ['status' => 'Failed', 'updated_at' => date('Y-m-d H:i:s')],
                ['id' => $schedule['id']]
            )->execute();
            self::log('FAILED #' . $schedule['id'] . ': no recipients with phone numbers in batch ' . $batchCode);

            return [
                'sent' => 0,
                'skipped' => 0,
                'remaining' => 0,
                'schedule_id' => $schedule['id'],
                'message' => 'No recipients with phone numbers',
            ];
        }

        $recipients = $db->createCommand()
            ->setSql(
                'SELECT v.id, v.pension_number, v.full_names, v.verification_code, v.pensioner_phone_no '
                . 'FROM sys_pensioners_verifications_logs v '
                . 'WHERE v.batch_code = :batch '
                . 'AND v.pensioner_phone_no IS NOT NULL AND v.pensioner_phone_no != "" '
                . 'AND NOT EXISTS ('
                . '  SELECT 1 FROM alerts_schedule_sms_items i '
                . '  WHERE i.schedule_id = :sid AND i.member_number = v.pension_number'
                . ') '
                . 'ORDER BY v.id ASC LIMIT :lim'
            )
            ->bindValue(':batch', $batchCode)
            ->bindValue(':sid', $schedule['id'])
            ->bindValue(':lim', $limit)
            ->queryAll();

        $sent = 0;
        $skipped = 0;
        foreach ($recipients as $row) {
            $message = 'Ndugu Mstaafu  ' . trim($row['full_names'])
                . ', katika zoezi la uhakiki wa Wastaafu wa ZSSF, unaotarajiwa kufanyika hivi karibuni '
                . 'utatakiwa kuonesha nambari ifuatayo ' . $row['verification_code']
                . ' pamoja na kitambulisho cha ZSSF wakati wa zoezi hilo. Ahsante';
            $recipient = self::formatPhone($row['pensioner_phone_no']);

            if ($dryRun) {
                self::log('DRY-RUN #' . $schedule['id'] . ' ' . $recipient . ': ' . $message);
                $sent++;
                continue;
            }

            $result = self::sendSms($recipient, $message, $error);
            if ($result === null) {
                self::log('FAILED #' . $schedule['id'] . ' ' . $recipient . ': ' . $error);
                $skipped++;
                continue;
            }

            $time = date('Y-m-d H:i:s');
            $db->createCommand()->insert('alerts_schedule_sms_items', [
                'date_time' => $time,
                'schedule_date_time' => $schedule['schedule_date'],
                'schedule_id' => $schedule['id'],
                'mobile_number' => $row['pensioner_phone_no'],
                'message' => $message,
                'delivery_status' => null,
                'current_status_id' => 1,
                'msg_category_id' => 3,
                'member_number' => $row['pension_number'],
            ])->execute();

            $db->createCommand()->insert('sys_sms_logs', [
                'date_time' => $time,
                'recipient_number' => $recipient,
                'message' => urlencode($message),
                'sms_status' => $result,
                'member_number' => '',
                'msg_category_id' => 3,
                'alert_id' => '',
            ])->execute();

            $db->createCommand()->update(
                'sys_pensioners_verifications_logs',
                ['sent_date_time' => $time],
                ['id' => $row['id']]
            )->execute();

            $sent++;
        }

        $remaining = (int)$db->createCommand()
            ->setSql(
                'SELECT COUNT(*) FROM sys_pensioners_verifications_logs v '
                . 'WHERE v.batch_code = :batch '
                . 'AND v.pensioner_phone_no IS NOT NULL AND v.pensioner_phone_no != "" '
                . 'AND NOT EXISTS ('
                . '  SELECT 1 FROM alerts_schedule_sms_items i '
                . '  WHERE i.schedule_id = :sid AND i.member_number = v.pension_number'
                . ')'
            )
            ->bindValue(':batch', $batchCode)
            ->bindValue(':sid', $schedule['id'])
            ->queryScalar();

        if (!$dryRun && $remaining === 0) {
            $db->createCommand()->update(
                'alerts_schedule',
                ['status' => 'Processed', 'updated_at' => date('Y-m-d H:i:s')],
                ['id' => $schedule['id']]
            )->execute();
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'remaining' => $remaining,
            'schedule_id' => $schedule['id'],
        ];
    }

    protected static function formatPhone($phone)
    {
        $phone = preg_replace('/\D/', '', $phone);
        if (strpos($phone, '255') === 0) {
            return $phone;
        }
        return '255' . ltrim($phone, '0');
    }

    protected static function sendSms($recipient, $message, &$error)
    {
        $url = self::GATEWAY_URL . '?'
            . http_build_query([
                'USERNAME' => self::GATEWAY_USER,
                'PASSWORD' => self::GATEWAY_PASS,
                'DESTADDR' => $recipient,
                'MESSAGE' => $message,
            ]);

        $response = AlertsSchedule::httpGet($url, $error);
        if ($response === null) {
            return null;
        }

        $decoded = json_decode(trim($response), true);
        if (is_array($decoded) && isset($decoded['results'][0]['status'])) {
            $status = (string)$decoded['results'][0]['status'];
            if ($status === '0') {
                return $status;
            }

            $error = 'Gateway rejected SMS with status ' . $status;
            return null;
        }

        $error = 'Unexpected gateway response: ' . trim($response);
        return null;
    }

    protected static function log($message)
    {
        $runtime = Yii::getAlias('@runtime');
        if (!is_dir($runtime)) {
            @mkdir($runtime, 0775, true);
        }
        @file_put_contents(
            $runtime . '/bulk-verification-sms.log',
            date('Y-m-d H:i:s') . ' ' . $message . PHP_EOL,
            FILE_APPEND
        );
        Yii::error($message, __METHOD__);
    }
}
