<?php

declare(strict_types=1);

namespace Tests;

use Bugo\SpamJudge\Http\CurlInitException;
use Bugo\SpamJudge\Http\HttpClient;
use Bugo\SpamJudge\Http\InvalidJsonException;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataSet;
use Testo\Test;

#[Test]
#[Covers(HttpClient::class)]
#[Covers(CurlInitException::class)]
#[Covers(InvalidJsonException::class)]
final class HttpClientTest
{
	public function postsSuccessfullyAndDecodesJsonArray(): void
	{
		Environment::reset();

		[$process, $url] = Environment::startRawGateway('{"ok":true}');

		$data = (new HttpClient())->post($url, 'secret', ['question' => 'x']);

		Environment::stopGateway($process);

		Assert::same($data, ['ok' => true]);
	}

	#[DataSet(['not-json'], 'invalid JSON body')]
	#[DataSet(['5'], 'non-array JSON body')]
	#[DataSet(['"str"'], 'JSON string body')]
	public function throwsInvalidJsonExceptionOnBadResponseBody(string $body): void
	{
		Environment::reset();

		[$process, $url] = Environment::startRawGateway($body);

		$client = new HttpClient();

		try {
			$client->post($url, 'secret', ['question' => 'x']);
			Assert::fail('Expected InvalidJsonException');
		} catch (InvalidJsonException) {
			Environment::stopGateway($process);
			Assert::true(true);
		}
	}

	public function throwsCurlInitExceptionWhenInitFails(): void
	{
		Environment::reset();

		$GLOBALS['spam_judge_force_curl_fail'] = true;

		$client = new HttpClient();

		try {
			$client->post('http://127.0.0.1:1', 'secret', ['question' => 'x']);
			Assert::fail('Expected CurlInitException');
		} catch (CurlInitException $e) {
			$GLOBALS['spam_judge_force_curl_fail'] = false;
			Assert::instanceOf($e, CurlInitException::class);
		}
	}
}
