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
    const BULK_VERIFICATION_API_URL =
        'https://mobile.zssf.or.tz/api2/public/index.php/pensioner-bulk-verification/';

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
            [['uid', 'msg_category_id'], 'integer'],
            [['schedule_date'], 'required'],
            [['created_at', 'updated_at', 'message_type'], 'safe'],
            [['status'], 'string', 'max' => 20],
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
        Yii::warning('Local cron processing was called; bulk SMS scheduling is API-managed.', __METHOD__);
        return 0;
    }

    public static function submitBulkVerification($scheduleDate)
    {
        $body = json_encode(['send_date' => $scheduleDate]);
        $error = null;
        $result = null;
        $errors = [];

        if (function_exists('curl_init')) {
            $result = self::postWithCurl(self::BULK_VERIFICATION_API_URL, $body, $error);
            if ($result === null) {
                $errors[] = 'curl: ' . $error;
            }
        } else {
            $errors[] = 'curl: extension not available';
        }

        if ($result === null && ini_get('allow_url_fopen')) {
            $result = self::postWithFopen(self::BULK_VERIFICATION_API_URL, $body, $error);
            if ($result === null) {
                $errors[] = 'fopen: ' . $error;
            }
        } elseif ($result === null) {
            $errors[] = 'fopen: allow_url_fopen disabled';
        }

        if ($result === null && function_exists('stream_socket_client')) {
            $result = self::postWithSocket(self::BULK_VERIFICATION_API_URL, $body, $error);
            if ($result === null) {
                $errors[] = 'socket: ' . $error;
            }
        }

        if ($result === null) {
            self::logApiSubmission($scheduleDate, 'Rejected', implode(' | ', $errors));
            return ['accepted' => false, 'error' => implode(' | ', $errors)];
        }

        $decoded = json_decode(trim($result), true);
        if (is_array($decoded) && isset($decoded['status']) && (string)$decoded['status'] === '200') {
            self::logApiSubmission($scheduleDate, 'Accepted', $decoded);
            return ['accepted' => true, 'error' => null, 'response' => $decoded];
        }

        $decodedError = is_array($decoded) ? json_encode($decoded) : trim($result);
        self::logApiSubmission($scheduleDate, 'Rejected', $decodedError);
        return [
            'accepted' => false,
            'error' => $decodedError !== '' ? $decodedError : 'Unexpected API response',
        ];
    }

    protected static function postWithCurl($url, $body, &$error)
    {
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

        return $response === false || $error ? null : $response;
    }

    protected static function postWithFopen($url, $body, &$error)
    {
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
            $error = $lastError['message'] ?? 'unknown';
            return null;
        }

        return self::extractHttpBody($response);
    }

    protected static function postWithSocket($url, $body, &$error)
    {
        $parts = parse_url($url);
        $host = $parts['host'];
        $port = isset($parts['port']) ? $parts['port'] : 443;
        $path = $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');

        $socket = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 30);
        if (!$socket) {
            $error = $errstr ?: 'connection failed';
            return null;
        }

        stream_set_timeout($socket, 30);
        $request = "POST {$path} HTTP/1.1\r\n"
            . "Host: {$host}\r\n"
            . "Content-Type: application/json\r\n"
            . "Content-Length: " . strlen($body) . "\r\n"
            . "Connection: close\r\n\r\n"
            . $body;
        fwrite($socket, $request);
        $response = stream_get_contents($socket);
        fclose($socket);

        if ($response === false) {
            $error = 'no response';
            return null;
        }

        return self::extractHttpBody($response);
    }

    protected static function extractHttpBody($response)
    {
        $pos = strpos($response, "\r\n\r\n");
        $head = $pos === false ? '' : substr($response, 0, $pos);
        $body = $pos === false ? $response : substr($response, $pos + 4);

        if (stripos($head, 'Transfer-Encoding: chunked') !== false) {
            $decoded = '';
            $offset = 0;
            while (($lineEnd = strpos($body, "\r\n", $offset)) !== false) {
                $size = hexdec(trim(substr($body, $offset, $lineEnd - $offset)));
                if ($size === 0) {
                    break;
                }
                $decoded .= substr($body, $lineEnd + 2, $size);
                $offset = $lineEnd + 2 + $size + 2;
            }
            return $decoded;
        }

        return $body;
    }

    public static function httpGet($url, &$error, $timeout = 10)
    {
        if (function_exists('curl_init')) {
            return self::getWithCurl($url, $error, $timeout);
        }

        if (ini_get('allow_url_fopen')) {
            return self::getWithFopen($url, $error, $timeout);
        }

        if (function_exists('stream_socket_client')) {
            return self::getWithSocket($url, $error, $timeout);
        }

        $error = 'No HTTP transport available';
        return null;
    }

    protected static function getWithCurl($url, &$error, $timeout)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        return $response === false || $error ? null : $response;
    }

    protected static function getWithFopen($url, &$error, $timeout)
    {
        $context = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => $timeout, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            $lastError = error_get_last();
            $error = $lastError['message'] ?? 'unknown';
            return null;
        }

        return self::extractHttpBody($response);
    }

    protected static function getWithSocket($url, &$error)
    {
        $parts = parse_url($url);
        $host = $parts['host'];
        $port = isset($parts['port']) ? $parts['port'] : 443;
        $path = $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');

        $socket = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 30);
        if (!$socket) {
            $error = $errstr ?: 'connection failed';
            return null;
        }

        stream_set_timeout($socket, 30);
        $request = "GET {$path} HTTP/1.1\r\n"
            . "Host: {$host}\r\n"
            . "Connection: close\r\n\r\n";
        fwrite($socket, $request);
        $response = stream_get_contents($socket);
        fclose($socket);

        if ($response === false) {
            $error = 'no response';
            return null;
        }

        return self::extractHttpBody($response);
    }

    protected static function logScheduleError(self $item, $message)
    {
        $line = date('Y-m-d H:i:s') . ' AlertsSchedule #' . $item->id . ': ' . $message . PHP_EOL;
        Yii::error($message, __METHOD__);
        $runtime = Yii::getAlias('@runtime');
        if (!is_dir($runtime)) {
            @mkdir($runtime, 0775, true);
        }
        @file_put_contents($runtime . '/alerts-schedule.log', $line, FILE_APPEND);
    }

    protected static function logApiSubmission($scheduleDate, $outcome, $response)
    {
        $details = is_array($response) ? json_encode($response) : (string)$response;
        $line = date('Y-m-d H:i:s') . ' Bulk SMS API '
            . $outcome . ' for ' . $scheduleDate . ': ' . $details . PHP_EOL;
        Yii::info($line, __METHOD__);
        $runtime = Yii::getAlias('@runtime');
        if (!is_dir($runtime)) {
            @mkdir($runtime, 0775, true);
        }
        @file_put_contents($runtime . '/bulk-sms-api.log', $line, FILE_APPEND);
    }
}
