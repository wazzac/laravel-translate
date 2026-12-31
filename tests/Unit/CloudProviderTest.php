<?php

namespace Wazza\DomTranslate\Tests\Unit;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Controllers\ApiTranslate\BingTranslate;
use Wazza\DomTranslate\Controllers\ApiTranslate\GoogleTranslate;
use Wazza\DomTranslate\Tests\TestCase;

class CloudProviderTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $history = [];

    private function client(Response ...$responses): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack]);
    }

    #[Test]
    public function google_sends_the_key_as_a_header_and_uses_timeouts(): void
    {
        config(['dom_translate.api.google.key' => 'secret-key']);
        $body = json_encode(['data' => ['translations' => [['translatedText' => 'Hallo']]]]);

        $result = (new GoogleTranslate($this->client(new Response(200, [], $body))))->cloudTranslate('Hello', 'de', 'en');

        $this->assertSame('Hallo', $result);
        $request = $this->history[0]['request'];
        $this->assertSame('secret-key', $request->getHeaderLine('X-goog-api-key'));
        $this->assertStringNotContainsString('secret-key', (string) $request->getUri());
        $this->assertSame(['target' => 'de', 'source' => 'en', 'q' => 'Hello'], json_decode((string) $request->getBody(), true));
        $this->assertGreaterThan(0, $this->history[0]['options']['timeout']);
        $this->assertGreaterThan(0, $this->history[0]['options']['connect_timeout']);
    }

    /** @return array<string, array{string, string}> */
    public static function azureCodes(): array
    {
        return [
            'unchanged' => ['nl', 'nl'],
            'chinese simplified' => ['zh-CN', 'zh-Hans'],
            'chinese traditional' => ['zh-TW', 'zh-Hant'],
            'hebrew' => ['iw', 'he'],
            'filipino' => ['tl', 'fil'],
            'norwegian' => ['no', 'nb'],
            'serbian' => ['sr', 'sr-Cyrl'],
        ];
    }

    #[Test]
    #[DataProvider('azureCodes')]
    public function bing_maps_language_codes_to_azure_codes(string $code, string $azure): void
    {
        config(['dom_translate.api.bing.key' => 'secret-key']);
        $body = json_encode([['translations' => [['text' => 'ok']]]]);

        $this->assertSame('ok', (new BingTranslate($this->client(new Response(200, [], $body))))->cloudTranslate('Hello', $code, 'en'));

        parse_str($this->history[0]['request']->getUri()->getQuery(), $query);
        $this->assertSame($azure, $query['to']);
        $this->assertSame('en', $query['from']);
        $this->assertGreaterThan(0, $this->history[0]['options']['timeout']);
    }

    #[Test]
    public function no_request_is_made_without_an_api_key(): void
    {
        foreach (['google' => GoogleTranslate::class, 'bing' => BingTranslate::class] as $name => $class) {
            config(["dom_translate.api.{$name}.key" => null]);
            try {
                (new $class($this->client(new Response(200))))->cloudTranslate('Hello', 'de', 'en');
                $this->fail('Expected an exception.');
            } catch (Exception $e) {
                $this->assertStringContainsString('API key', $e->getMessage());
            }
        }
        $this->assertSame([], $this->history);
    }

    #[Test]
    public function http_errors_include_the_status_code(): void
    {
        config(['dom_translate.api.google.key' => 'secret-key']);
        $this->expectExceptionMessage('403');

        (new GoogleTranslate($this->client(new Response(403))))->cloudTranslate('Hello', 'de', 'en');
    }

    #[Test]
    public function several_phrases_are_sent_in_one_request(): void
    {
        config(['dom_translate.api.google.key' => 'secret-key', 'dom_translate.api.bing.key' => 'secret-key']);
        $phrases = [7 => 'One', 9 => 'Two'];

        $google = json_encode(['data' => ['translations' => [['translatedText' => 'Eins'], ['translatedText' => 'Zwei']]]]);
        $this->assertSame(
            [7 => 'Eins', 9 => 'Zwei'],
            (new GoogleTranslate($this->client(new Response(200, [], $google))))->cloudTranslateBatch($phrases, 'de', 'en')
        );
        $bing = json_encode([['translations' => [['text' => 'Eins']]], ['translations' => [['text' => 'Zwei']]]]);
        $this->assertSame(
            [7 => 'Eins', 9 => 'Zwei'],
            (new BingTranslate($this->client(new Response(200, [], $bing))))->cloudTranslateBatch($phrases, 'de', 'en')
        );

        $this->assertCount(2, $this->history);
        $this->assertSame(['One', 'Two'], json_decode((string) $this->history[0]['request']->getBody(), true)['q']);
        $this->assertSame([['Text' => 'One'], ['Text' => 'Two']], json_decode((string) $this->history[1]['request']->getBody(), true));
    }

    #[Test]
    public function an_incomplete_batch_is_refused(): void
    {
        // the translations could otherwise be stored with the wrong phrases
        config(['dom_translate.api.google.key' => 'secret-key', 'dom_translate.api.bing.key' => 'secret-key']);
        $bodies = [
            GoogleTranslate::class => ['data' => ['translations' => [['translatedText' => 'Eins']]]],
            BingTranslate::class => [['translations' => [['text' => 'Eins']]]],
        ];

        foreach ($bodies as $class => $body) {
            try {
                (new $class($this->client(new Response(200, [], json_encode($body)))))->cloudTranslateBatch(['One', 'Two'], 'de', 'en');
                $this->fail('Expected an exception.');
            } catch (Exception $e) {
                $this->assertStringContainsString('No translation returned', $e->getMessage());
            }
        }
    }

    #[Test]
    public function the_configured_provider_is_resolved_from_the_container(): void
    {
        config(['dom_translate.api.provider' => 'bing']);
        $this->assertInstanceOf(BingTranslate::class, app(CloudTranslateInterface::class));
    }
}
