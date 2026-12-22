<?php

use PHPUnit\Framework\TestCase;
use Tartan\IranianSms\Adapter\FarazSms;
use Tartan\IranianSms\Exception;
use Tartan\IranianSms\Factory;

class FarazSmsTest extends TestCase
{
    private static $serverProcess;
    private static $port;
    private static $logFile;

    public static function setUpBeforeClass(): void
    {
        self::$logFile = sys_get_temp_dir() . '/farazsms-mock-request.json';
        self::$port    = self::findFreePort();

        $router = __DIR__ . '/mock/farazsms-router.php';
        $command = sprintf(
            'php -S 127.0.0.1:%d %s',
            self::$port,
            escapeshellarg($router)
        );

        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['file', '/tmp/farazsms-mock-server.log', 'w'],
            2 => ['file', '/tmp/farazsms-mock-server.log', 'a'],
        ];

        self::$serverProcess = proc_open($command, $descriptor, $pipes);
        self::waitForServer();
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProcess)) {
            $status = proc_get_status(self::$serverProcess);
            if (!empty($status['pid'])) {
                posix_kill($status['pid'], SIGTERM);
            }
            proc_close(self::$serverProcess);
        }
    }

    protected function setUp(): void
    {
        file_put_contents(sys_get_temp_dir() . '/farazsms-mock-mode.txt', 'success');
        $GLOBALS['__iranian_sms_config']['farazsms'] = [
            'gateway'       => 'http://127.0.0.1:' . self::$port,
            'api_key'       => 'test-api-key',
            'sender'        => '3000505',
            'number_format' => 'english',
            'sender2'       => [
                'gateway'       => 'http://127.0.0.1:' . self::$port,
                'api_key'       => 'second-api-key',
                'sender'        => '3000506',
                'number_format' => 'persian',
            ],
        ];

        if (file_exists(self::$logFile)) {
            unlink(self::$logFile);
        }
    }

    public function testFactoryCreatesFarazSmsAdapter()
    {
        $adapter = (new Factory())->make('farazsms');

        $this->assertInstanceOf(FarazSms::class, $adapter);
    }

    public function testSendPostsSimpleSmsPayload()
    {
        $adapter = new FarazSms();
        $result  = $adapter->send('09120000000', 'Message text');

        $this->assertSame(12345, $result);

        $request = $this->lastRequest();
        $this->assertSame('POST', $request['method']);
        $this->assertSame('/ws/v1/sms/simple', $request['uri']);
        $this->assertSame('test-api-key', $this->header($request, 'Api-Key'));
        $this->assertSame('application/json', $this->header($request, 'Content-Type'));
        $this->assertSame('application/json', $this->header($request, 'Accept'));

        $payload = json_decode($request['body'], true);
        $this->assertSame('Message text', $payload['text']);
        $this->assertSame(['09120000000'], $payload['recipients']);
        $this->assertSame('3000505', $payload['line_number']);
        $this->assertSame('english', $payload['number_format']);
    }

    public function testSendNormalizesPrefixedNumbers()
    {
        $adapter = new FarazSms();
        $adapter->send('+989120000000', 'Message text');

        $payload = json_decode($this->lastRequest()['body'], true);
        $this->assertSame(['09120000000'], $payload['recipients']);
    }

    public function testSendUsesNamedAccountConfig()
    {
        $adapter = new FarazSms('sender2');
        $adapter->send('09120000000', 'Named account');

        $request = $this->lastRequest();
        $payload = json_decode($request['body'], true);

        $this->assertSame('second-api-key', $this->header($request, 'Api-Key'));
        $this->assertSame('3000506', $payload['line_number']);
        $this->assertSame('persian', $payload['number_format']);
    }

    public function testVerifyPostsPatternPayload()
    {
        $adapter = new FarazSms();
        $result  = $adapter->Verify('09120000000', 1, 'pattern_code', ['code' => '12345']);

        $this->assertSame(12345, $result);

        $request = $this->lastRequest();
        $this->assertSame('POST', $request['method']);
        $this->assertSame('/ws/v1/sms/pattern', $request['uri']);

        $payload = json_decode($request['body'], true);
        $this->assertSame('pattern_code', $payload['code']);
        $this->assertSame('09120000000', $payload['recipient']);
        $this->assertSame(['code' => '12345'], $payload['attributes']);
        $this->assertSame('3000505', $payload['line_number']);
        $this->assertSame('english', $payload['number_format']);
    }

    public function testVerifyMapsSingleOtpArgumentToCodeAttribute()
    {
        $adapter = new FarazSms();
        $adapter->Verify('09120000000', 1, 'pattern_code', '12345');

        $payload = json_decode($this->lastRequest()['body'], true);
        $this->assertSame(['code' => '12345'], $payload['attributes']);
    }

    public function testCreditReturnsBalanceAmount()
    {
        $adapter = new FarazSms();
        $result  = $adapter->credit();

        $this->assertSame(5000, $result);

        $request = $this->lastRequest();
        $this->assertSame('GET', $request['method']);
        $this->assertSame('/ws/v1/account/balance', $request['uri']);
        $this->assertSame('test-api-key', $this->header($request, 'Api-Key'));
    }

    public function testSendRejectsInvalidNumber()
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Number format is incorrect');

        $adapter = new FarazSms();
        $adapter->send('12345', 'Message text');
    }

    public function testSendThrowsWhenApiReturnsError()
    {
        file_put_contents(sys_get_temp_dir() . '/farazsms-mock-mode.txt', 'error');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid request');

        $adapter = new FarazSms();
        $adapter->send('09120000000', 'Message text');
    }

    public function testUnauthorizedApiKeyThrowsException()
    {
        file_put_contents(sys_get_temp_dir() . '/farazsms-mock-mode.txt', 'unauthorized');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Unauthorized');

        $adapter = new FarazSms();
        $adapter->credit();
    }

    private function lastRequest()
    {
        $this->assertFileExists(self::$logFile);

        return json_decode(file_get_contents(self::$logFile), true);
    }

    private function header(array $request, $name)
    {
        foreach ($request['headers'] as $header => $value) {
            if (strcasecmp($header, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    private static function findFreePort()
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $name   = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr(strrchr($name, ':'), 1);
    }

    private static function waitForServer()
    {
        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', self::$port);
            if ($connection) {
                fclose($connection);
                return;
            }
            usleep(50000);
        }

        throw new RuntimeException('Faraz SMS mock server did not start');
    }
}
