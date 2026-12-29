<?php

declare(strict_types=1);

// SMF function stubs must stay in the global namespace, so the Environment
// class is declared in a separate Tests namespace block at the bottom.

namespace {
	if (! defined('SMF')) {
		define('SMF', true);
	}

	if (! function_exists('add_integration_function')) {
		function add_integration_function(string $hook, string $callback, bool $replace): void
		{
			$GLOBALS['spam_judge_hooks'][] = [$hook, $callback, $replace];
		}
	}

	if (! function_exists('loadLanguage')) {
		function loadLanguage(string $language): void
		{
			$GLOBALS['spam_judge_languages'][] = $language;
		}
	}

	if (! function_exists('log_error')) {
		function log_error(string $message): void
		{
			$GLOBALS['spam_judge_errors'][] = $message;
		}
	}

	if (! function_exists('loadGeneralSettingParameters')) {
		function loadGeneralSettingParameters(array $subActions, string $default): void
		{
			$GLOBALS['spam_judge_general_settings'] = [$subActions, $default];
		}
	}

	if (! function_exists('prepareDBSettingContext')) {
		function prepareDBSettingContext(array $config): void
		{
			$GLOBALS['spam_judge_prepared_settings'] = $config;
		}
	}

	if (! function_exists('checkSession')) {
		function checkSession(): void
		{
			$GLOBALS['spam_judge_check_session'] = true;
		}
	}

	if (! function_exists('saveDBSettings')) {
		function saveDBSettings(array $config): void
		{
			$GLOBALS['spam_judge_saved_settings'] = $config;
		}
	}

	if (! function_exists('redirectexit')) {
		function redirectexit(string $url): never
		{
			throw new RuntimeException('redirect:' . $url);
		}
	}

	if (! function_exists('createList')) {
		function createList(array $config): void
		{
			$GLOBALS['spam_judge_list'] = $config;
		}
	}

	if (! function_exists('timeformat')) {
		function timeformat(int $log_time, bool|string $show_today = true, ?string $tzid = null): string
		{
			return (string) $log_time;
		}
	}

	require_once __DIR__ . '/../vendor/autoload.php';
}

namespace Tests {
	use Random\RandomException;
	use RuntimeException;
	use stdClass;
	use const DIRECTORY_SEPARATOR;

	final class Environment
	{
		public static function reset(): void
		{
			$GLOBALS['modSettings'] = [];
			$GLOBALS['user_info']   = [];

			$GLOBALS['txt'] = [
				'spam_judge_enabled'                     => 'Enable %s',
				'spam_judge_error_invalid_json'          => 'invalid JSON',
				'spam_judge_error_invalid_response'      => 'invalid response',
				'spam_judge_error_invalid_answer'        => 'invalid answer',
				'spam_judge_error_invalid_probabilities' => 'invalid probabilities',
				'spam_judge_error_missing_config'        => 'missing configuration',
				'spam_judge_error_encode'                => 'encode failure',
				'spam_judge_error_curl_init'             => 'curl init failure',
				'spam_judge_error_request'               => 'request failure: %s',
				'spam_judge_error_http'                  => 'http failure: %d',
				'spam_judge_gateway_url_desc'            => 'Gateway URL',
				'spam_judge_no_group'                    => 'None',
				'logs'                                   => 'Logs',
				'spam_judge_action_none'                 => 'None',
				'spam_judge_action_restricted'           => 'Restricted',
				'spam_judge_action_unapproved'           => 'Unapproved',
				'spam_judge_no_items'                    => 'No items',
				'date'                                   => 'Date',
				'spam_judge_type'                        => 'Type',
				'message'                                => 'Message',
				'registration_center'                    => 'Registration',
				'who_member'                             => 'Member',
				'spam_judge_verdict'                     => 'Verdict',
				'spam_judge_action'                      => 'Action',
			];

			$GLOBALS['spam_judge_hooks']             = [];
			$GLOBALS['spam_judge_errors']            = [];
			$GLOBALS['spam_judge_inserts']           = [];
			$GLOBALS['spam_judge_queries']           = [];
			$GLOBALS['spam_judge_db_rows']           = [];
			$GLOBALS['spam_judge_db_frees']          = [];
			$GLOBALS['spam_judge_languages']         = [];
			$GLOBALS['spam_judge_prepared_settings'] = null;
			$GLOBALS['spam_judge_general_settings']  = null;
			$GLOBALS['spam_judge_gateway_routers']   = [];
			$GLOBALS['spam_judge_gateway_capture']   = null;
			$GLOBALS['spam_judge_gateway_captures']  = [];

			$GLOBALS['smcFunc'] = [
				'db_insert' => static function (...$arguments): void {
					$GLOBALS['spam_judge_inserts'][] = $arguments;
				},
				'db_query' => static function (string $identifier, string $query, array $params = []): object {
					$GLOBALS['spam_judge_queries'][] = ['query' => $query, 'params' => $params];

					return new stdClass();
				},
				'db_fetch_assoc' => static function (): ?array {
					return array_shift($GLOBALS['spam_judge_db_rows']);
				},
				'db_free_result' => static function (): void {
					$GLOBALS['spam_judge_db_frees'][] = true;
				},
			];

			$_GET     = [];
			$_POST    = [];
			$_REQUEST = [];

			$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		}

		/**
		 * @throws RandomException
		 */
		public static function startGateway(string $verdict, string $apiType = 'system_one'): array
		{
			$systemOne = json_encode([
				'answers' => [
					'classification' => [
						'type'          => 'choice',
						'choice'        => $verdict,
						'probabilities' => ['ham' => 0.01, 'spam' => 0.98, 'review' => 0.01],
					],
				],
			]);

			$openai = json_encode([
				'answers' => [
					[
						'name'          => 'classification',
						'type'          => 'choice',
						'choice'        => $verdict,
						'probability'   => $verdict === 'spam' ? 0.98 : ($verdict === 'ham' ? 0.98 : 0.02),
						'probabilities' => [
							['value' => 'ham', 'probability' => $verdict === 'ham' ? 0.98 : 0.01],
							['value' => 'spam', 'probability' => $verdict === 'spam' ? 0.98 : 0.01],
							['value' => 'review', 'probability' => $verdict === 'review' ? 0.98 : 0.01],
						],
					],
				],
			]);

			$body = $apiType === 'openai' ? $openai : $systemOne;

			$capture = tempnam(sys_get_temp_dir(), 'spam-judge-capture-');
			$GLOBALS['spam_judge_gateway_capture'] = $capture;
			$GLOBALS['spam_judge_gateway_captures'][] = $capture;

			return self::launchGateway(
				'<?php file_put_contents(' . var_export($capture, true) . ', file_get_contents("php://input")); echo '
				. var_export($body, true) . ';'
			);
		}

		public static function receivedRequest(): string
		{
			$capture = $GLOBALS['spam_judge_gateway_capture'] ?? null;

			return is_string($capture) && is_file($capture) ? (string) file_get_contents($capture) : '';
		}

		/**
		 * @throws RandomException
		 */
		public static function startFailingGateway(): array
		{
			return self::launchGateway('<?php http_response_code(500); echo "error";');
		}

		/**
		 * @throws RandomException
		 */
		public static function startRawGateway(string $body): array
		{
			return self::launchGateway('<?php echo ' . var_export($body, true) . ';');
		}

		/**
		 * @throws RandomException
		 */
		private static function launchGateway(string $routerBody): array
		{
			$router = tempnam(sys_get_temp_dir(), 'spam-judge-router-');

			file_put_contents($router, $routerBody);

			$null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';

			$process = null;

			// Pick a port that is not already accepting connections (e.g. a leftover
			// gateway from a crashed/aborted run) so requests never hit a stale server.
			// If the port is occupied or the server fails to start, just try another one.
			// stream_socket_server() attempts to bind and fails immediately if the address
			// is taken — unlike fsockopen(), which on some Windows setups blocks until the
			// connect timeout even for free ports.
			for ($attempt = 0; $attempt < 25; $attempt++) {
				$port = random_int(20000, 40000);

				$probe = @stream_socket_server('tcp://127.0.0.1:' . $port, $probeErrno, $probeErrstr);
				if ($probe === false) {
					continue; // Port occupied — try the next one.
				}

				fclose($probe); // Port is free — use it.

				$candidate = proc_open(
					[PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
					[1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
					$pipes,
				);

				if (is_resource($candidate)) {
					$process = $candidate;
					break;
				}
			}

			if (! is_resource($process)) {
				throw new RuntimeException('Unable to start test gateway.');
			}

			for ($attempt = 0; $attempt < 100; $attempt++) {
				$socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.5);

				if ($socket !== false) {
					fclose($socket);
					break;
				}

				usleep(10_000);
			}

			$GLOBALS['spam_judge_gateway_routers'][] = $router;

			return [$process, 'http://127.0.0.1:' . $port];
		}

		public static function stopGateway(mixed $process): void
		{
			if (is_resource($process)) {
				// Give the server a short moment to exit on its own before resorting to
				// a force-kill. Spawning `taskkill` for every gateway is expensive on
				// Windows, so only fall back to it when the process is still alive.
				proc_terminate($process);

				$status = proc_get_status($process);

				for ($i = 0; $i < 3 && ! empty($status['running']); $i++) {
					usleep(10_000);
					$status = proc_get_status($process);
				}

				if (! empty($status['running'])) {
					if (DIRECTORY_SEPARATOR === '\\' && ! empty($status['pid'])) {
						@exec(sprintf('taskkill /F /T /PID %d 2>NUL', (int) $status['pid']));
					}
				}

				proc_close($process);
			}

			foreach ($GLOBALS['spam_judge_gateway_routers'] as $router) {
				if (is_file($router)) {
					unlink($router);
				}
			}

			foreach ($GLOBALS['spam_judge_gateway_captures'] as $capture) {
				if (is_file($capture)) {
					unlink($capture);
				}
			}

			$GLOBALS['spam_judge_gateway_routers'] = [];
			$GLOBALS['spam_judge_gateway_captures'] = [];
		}
	}
}

namespace Bugo\SpamJudge\Http {

	// Test-only shim that lets suites force a failed curl_init() without touching
	// production code. It delegates to the real cURL handle unless the global
	// flag is set, so the rest of the suite behaves exactly as before.
	if (! function_exists(__NAMESPACE__ . '\curl_init')) {
		function curl_init(?string $url = null): \CurlHandle|false
		{
			global $spam_judge_force_curl_fail;

			if (! empty($spam_judge_force_curl_fail)) {
				return false;
			}

			return \curl_init($url);
		}
	}
}
