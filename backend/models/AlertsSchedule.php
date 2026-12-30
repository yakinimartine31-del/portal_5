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
            self::logScheduleError($item, 'No processor for category ' . $item->msg_category_id);
            return false;
        }

        $url = 'https://mobile.zssf.or.tz/api2/public/index.php/pensioner-bulk-verification/';
        $body = json_encode(['send_date' => $item->schedule_date]);

        $result = null;
        $errors = [];

        if (function_exists('curl_init')) {
            $result = self::postWithCurl($url, $body, $error);
            if ($result === null) {
                $errors[] = 'curl: ' . $error;
            }
        } else {
            $errors[] = 'curl: extension not available';
        }

        if ($result === null && ini_get('allow_url_fopen')) {
            $result = self::postWithFopen($url, $body, $error);
            if ($result === null) {
                $errors[] = 'fopen: ' . $error;
            }
        } elseif ($result === null) {
            $errors[] = 'fopen: allow_url_fopen disabled';
        }

        if ($result === null && function_exists('stream_socket_client')) {
            $result = self::postWithSocket($url, $body, $error);
            if ($result === null) {
                $errors[] = 'socket: ' . $error;
            }
        }

        if ($result === null) {
            self::logScheduleError($item, implode(' | ', $errors));
            return false;
        }

        $decoded = json_decode(trim($result), true);
        if (is_array($decoded) && isset($decoded['status']) && (string)$decoded['status'] === '200') {
            return true;
        }

        self::logScheduleError($item, 'Unexpected response: ' . trim($result));
        return false;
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

    public static function httpGet($url, &$error)
    {
        $result = null;
        $errors = [];

        if (function_exists('curl_init')) {
            $result = self::getWithCurl($url, $error);
            if ($result === null) {
                $errors[] = 'curl: ' . $error;
            }
        } else {
            $errors[] = 'curl: extension not available';
        }

        if ($result === null && ini_get('allow_url_fopen')) {
            $result = self::getWithFopen($url, $error);
            if ($result === null) {
                $errors[] = 'fopen: ' . $error;
            }
        } elseif ($result === null) {
            $errors[] = 'fopen: allow_url_fopen disabled';
        }

        if ($result === null && function_exists('stream_socket_client')) {
            $result = self::getWithSocket($url, $error);
            if ($result === null) {
                $errors[] = 'socket: ' . $error;
            }
        }

        if ($result === null) {
            $error = implode(' | ', $errors);
        }

        return $result;
    }

    protected static function getWithCurl($url, &$error)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        return $response === false || $error ? null : $response;
    }

    protected static function getWithFopen($url, &$error)
    {
        $context = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => 30, 'ignore_errors' => true],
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
}
