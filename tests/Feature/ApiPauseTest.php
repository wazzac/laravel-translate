<?php

namespace Wazza\DomTranslate\Tests\Feature;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Controllers\TranslateController;
use Wazza\DomTranslate\Tests\TestCase;
use Wazza\DomTranslate\Translation;

/**
 * What happens to the other phrases, and to the next page views, after the API answered with an error.
 * Uses the real providers with a fake HTTP connection.
 */
class ApiPauseTest extends TestCase
{
    private int $calls = 0;

    private int $status = 200;

    private string $error = 'Something is wrong';

    /** @var array<int, string> */
    private array $logged = [];

    private function useProvider(string $name): void
    {
        config([
            'dom_translate.api.provider' => $name,
            "dom_translate.api.{$name}.key" => 'secret-key',
            'dom_translate.logging.level' => 1,
        ]);
        Log::listen(function ($log) {
            $this->logged[] = $log->message;
        });

        $handler = function () use ($name) {
            $this->calls++;
            $body = match (true) {
                $this->status !== 200 => ['error' => ['code' => $this->status, 'message' => $this->error]],
                $name === 'google' => ['data' => ['translations' => [['translatedText' => 'translated']]]],
                default => [['translations' => [['text' => 'translated']]]],
            };
            return Create::promiseFor(new Response($this->status, [], json_encode($body)));
        };
        $class = config("dom_translate.api.{$name}.controller");
        $this->app->instance(CloudTranslateInterface::class, new $class(new Client(['handler' => HandlerStack::create($handler)])));
    }

    /** Render a page with new phrases, as a new request. */
    private function visitPage(string $expected = 'source'): void
    {
        $this->app->forgetScopedInstances();

        foreach (['One', 'Two', 'Three'] as $phrase) {
            $this->assertSame(
                $expected === 'source' ? $phrase : $expected,
                app(TranslateController::class)->translate($phrase, 'de', 'en')
            );
        }
    }

    /** @return array<string, array{string, int, bool}> */
    public static function pausingErrors(): array
    {
        $cases = [];
        foreach (['google', 'bing'] as $provider) {
            foreach ([401 => true, 403 => true, 429 => false, 500 => false, 503 => false] as $status => $refused) {
                $cases["{$provider} {$status}"] = [$provider, $status, $refused];
            }
        }
        return $cases;
    }

    #[Test]
    #[DataProvider('pausingErrors')]
    public function a_page_makes_one_call_when_the_api_answers_with_an_error(string $provider, int $status, bool $refused): void
    {
        $this->useProvider($provider);
        $this->status = $status;

        $this->visitPage();
        $this->assertSame(1, $this->calls);
        $this->assertCount(1, preg_grep('/' . $status . '.*Something is wrong/', $this->logged));

        // only a refused key also pauses the next page views
        $this->visitPage();
        $this->assertSame($refused ? 1 : 2, $this->calls);
        $this->assertCount($refused ? 1 : 2, preg_grep('/Something is wrong/', $this->logged));

        $this->status = 200;
        $this->travel(301)->seconds();
        $this->visitPage('translated');
        $this->assertSame(3, Translation::count());
    }

    #[Test]
    #[DataProvider('providers')]
    public function a_400_does_not_pause(string $provider): void
    {
        $this->useProvider($provider);
        $this->status = 400;

        $this->visitPage();
        $this->assertSame(3, $this->calls);
    }

    /** @return array<string, array{string}> */
    public static function providers(): array
    {
        return ['google' => ['google'], 'bing' => ['bing']];
    }

    #[Test]
    #[DataProvider('providers')]
    public function a_new_api_key_ends_the_pause(string $provider): void
    {
        $this->useProvider($provider);
        $this->status = 403;
        $this->visitPage();

        $this->status = 200;
        config(["dom_translate.api.{$provider}.key" => 'new-key']);
        $this->visitPage('translated');
    }

    #[Test]
    public function the_api_key_is_not_logged(): void
    {
        $this->useProvider('google');
        $this->status = 403;
        $this->error = "Consumer 'api_key:secret-key' has been suspended.";
        $this->visitPage();

        $this->assertCount(1, preg_grep('/has been suspended/', $this->logged));
        $this->assertSame([], preg_grep('/secret-key/', $this->logged));
    }

    #[Test]
    public function translations_work_without_a_working_cache(): void
    {
        $this->useProvider('google');
        Cache::shouldReceive('get', 'put')->andThrow(new \RuntimeException('No cache table'));

        $this->visitPage('translated');

        Translation::query()->delete();
        $this->status = 403;
        $this->calls = 0;
        $this->visitPage();
        $this->assertSame(1, $this->calls);
    }

    #[Test]
    public function the_time_spent_on_api_calls_can_be_limited(): void
    {
        $cloud = new class implements CloudTranslateInterface {
            public int $calls = 0;

            public function cloudTranslate(?string $phrase = null, ?string $langdest = null, ?string $langsrc = null): string
            {
                $this->calls++;
                usleep(20000);
                return "[{$langdest}] {$phrase}";
            }
        };
        $this->app->instance(CloudTranslateInterface::class, $cloud);
        config(['dom_translate.api_time_limit' => '0.01']);

        foreach ([['[de] One', 'Two', 'Three'], ['[de] One', '[de] Two', 'Three'], ['[de] One', '[de] Two', '[de] Three']] as $visit => $expected) {
            $this->app->forgetScopedInstances();
            $shown = array_map(fn ($phrase) => app(TranslateController::class)->translate($phrase, 'de', 'en'), ['One', 'Two', 'Three']);
            $this->assertSame($expected, $shown);
            $this->assertSame($visit + 1, $cloud->calls);
        }
    }
}
