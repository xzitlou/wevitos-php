<?php

namespace Wevitos;

/**
 * Wevitos error tracking client for PHP.
 *
 * Usage:
 *   \Wevitos\Wevitos::init(['apiKey' => 'YOUR_KEY']);
 *   \Wevitos\Wevitos::notify($exception);
 */
class Wevitos
{
    private static ?self $instance = null;

    private string $apiKey;
    private string $environment;
    private string $release;
    private string $serverName;
    private string $endpoint = 'https://wevitos.com/api/ingest/events/';

    private function __construct(array $config)
    {
        $this->apiKey = $config['apiKey'] ?? '';
        $this->environment = $config['environment'] ?? 'production';
        $this->release = $config['release'] ?? '';
        $this->serverName = $config['serverName'] ?? gethostname();
    }

    /**
     * Initialize the Wevitos client.
     */
    public static function init(array $config): self
    {
        self::$instance = new self($config);
        return self::$instance;
    }

    /**
     * Get the current client instance.
     */
    public static function getInstance(): ?self
    {
        return self::$instance;
    }

    /**
     * Report an exception to Wevitos.
     */
    public static function notify(\Throwable $exception, array $extra = []): void
    {
        if (self::$instance === null) {
            return;
        }
        self::$instance->send($exception, $extra);
    }

    /**
     * Register as global exception and error handler.
     */
    public static function registerHandlers(): void
    {
        set_exception_handler(function (\Throwable $e) {
            self::notify($e);
            throw $e;
        });

        set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
            self::notify(new \ErrorException($errstr, 0, $errno, $errfile, $errline));
            return false;
        });
    }

    private function send(\Throwable $exception, array $extra = []): void
    {
        $stacktrace = $this->extractStacktrace($exception);

        $metadata = [];
        if (!empty($extra)) {
            $metadata['extra'] = $extra;
        }
        if (!empty($_SERVER['REQUEST_METHOD'])) {
            $metadata['request'] = $this->extractRequest();
        }

        $payload = [
            'exception_class' => get_class($exception),
            'message' => $exception->getMessage(),
            'stacktrace' => $stacktrace,
            'metadata' => $metadata,
            'server_name' => $this->serverName,
            'environment' => $this->environment,
            'release' => $this->release,
        ];

        $this->sendPayload($payload);
    }

    private function extractStacktrace(\Throwable $exception): array
    {
        $frames = [];

        // Add the exception location as the last frame
        $trace = $exception->getTrace();

        foreach ($trace as $frame) {
            $frames[] = [
                'file' => $frame['file'] ?? '<internal>',
                'line' => $frame['line'] ?? 0,
                'function' => isset($frame['class'])
                    ? $frame['class'] . $frame['type'] . $frame['function']
                    : ($frame['function'] ?? '<unknown>'),
            ];
        }

        // Add the exception origin point
        $frames[] = [
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'function' => '<throw>',
        ];

        return array_reverse($frames);
    }

    private function extractRequest(): array
    {
        $data = [
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'url' => ($_SERVER['REQUEST_SCHEME'] ?? 'http') . '://'
                . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                . ($_SERVER['REQUEST_URI'] ?? '/'),
        ];

        // Safe headers
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0 && !in_array($key, ['HTTP_COOKIE', 'HTTP_AUTHORIZATION'])) {
                $name = str_replace('_', '-', substr($key, 5));
                $headers[$name] = $value;
            }
        }
        if (!empty($headers)) {
            $data['headers'] = $headers;
        }

        return $data;
    }

    private function sendPayload(array $payload): void
    {
        $json = json_encode($payload);
        if ($json === false) {
            return;
        }

        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-API-Key: ' . $this->apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        curl_exec($ch);
        curl_close($ch);
    }
}
