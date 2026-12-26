<?php

namespace Wazza\DomTranslate\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Wazza\DomTranslate\Contracts\CloudTranslateInterface;
use Wazza\DomTranslate\Controllers\TranslateController;
use Wazza\DomTranslate\Language;
use Wazza\DomTranslate\Phrase;
use Wazza\DomTranslate\Tests\TestCase;
use Wazza\DomTranslate\Translation;

class AdminTest extends TestCase
{
    private const URL = '/translations-admin';
    private const PASSWORD = 'correct horse battery';

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('dom_translate.admin.enabled', true);
        $app['config']->set('auth.guards.staff', ['driver' => 'session', 'provider' => 'users']);
    }

    private function admin(array $config): void
    {
        foreach ($config as $key => $value) {
            config(["dom_translate.admin.{$key}" => $value]);
        }
    }

    private function user(int|string $id, ?string $email = null, bool $verified = true): User
    {
        $user = new class extends User {
            use MustVerifyEmail;
            protected $guarded = [];
            protected $keyType = 'string';
        };

        return $user->forceFill(['id' => (string) $id, 'email' => $email, 'email_verified_at' => $verified ? now() : null]);
    }

    private function passwordMode(): void
    {
        $this->admin([
            'access' => 'password',
            'username' => 'translator',
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
    }

    private function login(string $username = 'translator', string $password = self::PASSWORD)
    {
        return $this->post(self::URL . '/login', compact('username', 'password'));
    }

    private function actAsEditor(): void
    {
        $this->admin(['user_ids' => '1']);
        $this->actingAs($this->user(1));
    }

    private function translation(string $phrase, string $value, string $language = 'nl'): Translation
    {
        $model = Phrase::factory()->create(['value' => $phrase, 'hash' => \Wazza\DomTranslate\Helpers\PhraseHelper::hash($phrase)]);

        return Translation::factory()->create([
            'phrase_id' => $model->id,
            'language_id' => Language::where('code', $language)->value('id'),
            'value' => $value,
        ]);
    }

    // ---------------------------------------------------------------- access

    #[Test]
    public function it_does_not_exist_when_disabled(): void
    {
        $this->actAsEditor();
        $this->get(self::URL)->assertOk();
        $this->admin(['enabled' => false]);
        $this->get(self::URL)->assertNotFound();
        $this->post(self::URL . '/1')->assertNotFound();
    }

    #[Test]
    public function users_mode_only_admits_listed_ids(): void
    {
        $this->admin(['user_ids' => ' 1, 42 ']);
        $this->actingAs($this->user(42))->get(self::URL)->assertOk();
        foreach (['4', '142', '', '01', '42abc'] as $id) {
            $this->actingAs($this->user($id))->get(self::URL)->assertForbidden();
        }

        $this->admin(['user_ids' => [7]]);
        $this->actingAs($this->user(7))->get(self::URL)->assertOk();
        $this->actingAs($this->user(42))->get(self::URL)->assertForbidden();
    }

    #[Test]
    public function users_mode_only_admits_listed_emails_that_are_verified(): void
    {
        $this->admin(['user_emails' => 'Admin@example.com']);
        $this->actingAs($this->user(5, 'admin@example.com'))->get(self::URL)->assertOk();
        $this->actingAs($this->user(5, 'admin@example.com', false))->get(self::URL)->assertForbidden();
        $this->actingAs($this->user(5, 'other@example.com'))->get(self::URL)->assertForbidden();
        // a user model that cannot tell whether the address is verified
        $this->actingAs(new GenericUser(['id' => 5, 'email' => 'admin@example.com']))->get(self::URL)->assertForbidden();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function closedConfigs(): array
    {
        return [
            'defaults' => [[]],
            'blank list' => [['user_ids' => ' , ']],
            'null lists' => [['user_ids' => null, 'user_emails' => null]],
            'misspelled mode' => [['access' => 'user', 'user_ids' => '1']],
            'no mode' => [['access' => null, 'user_ids' => '1']],
            'unknown guard' => [['guard' => 'nope', 'user_ids' => '1']],
            'other guard' => [['guard' => 'staff', 'user_ids' => '1']],
            'undefined gate' => [['access' => 'gate', 'user_ids' => '1']],
            'blank gate' => [['access' => 'gate', 'gate' => '', 'user_ids' => '1']],
        ];
    }

    #[Test]
    #[DataProvider('closedConfigs')]
    public function incomplete_or_wrong_settings_admit_nobody(array $config): void
    {
        $this->admin($config);
        $id = $this->translation('Hello', 'Hallo')->id;
        $this->actingAs($this->user(1, 'a@example.com'));

        $this->get(self::URL)->assertForbidden();
        $this->post(self::URL . "/{$id}", ['value' => 'x'])->assertForbidden();
        $this->post(self::URL . "/{$id}/restore")->assertForbidden();
        $this->get(self::URL . '/login')->assertNotFound();
        $this->assertSame('Hallo', Translation::find($id)->value);
    }

    #[Test]
    public function gate_mode_uses_the_named_gate_and_guard(): void
    {
        $this->admin(['access' => 'gate', 'gate' => 'edit-texts', 'guard' => 'staff']);
        Gate::define('edit-texts', fn ($user) => $user->getAuthIdentifier() === '3');

        $this->actingAs($this->user(3), 'web')->get(self::URL)->assertForbidden();
        $this->actingAs($this->user(3), 'staff')->get(self::URL)->assertOk();
        $this->actingAs($this->user(4), 'staff')->get(self::URL)->assertForbidden();
    }

    #[Test]
    public function guests_are_sent_to_the_login_page_of_the_site_if_it_has_one(): void
    {
        $this->admin(['user_ids' => '1']);
        $this->get(self::URL)->assertForbidden();
        $this->getJson(self::URL)->assertUnauthorized();

        Route::get('/login', fn () => 'login')->name('login');
        Route::getRoutes()->refreshNameLookups();
        $this->get(self::URL)->assertRedirect('/login');
    }

    // ---------------------------------------------------------------- password mode

    #[Test]
    public function password_mode_logs_in_and_out(): void
    {
        $this->passwordMode();
        $this->get(self::URL)->assertRedirect(self::URL . '/login');
        $this->get(self::URL . '/login')->assertOk()->assertSee('Password');

        $this->login('translator', 'wrong')->assertSessionHasErrors('username');
        $this->login('someone', self::PASSWORD)->assertSessionHasErrors('username');
        $this->get(self::URL)->assertRedirect(self::URL . '/login');

        $this->login()->assertRedirect(self::URL);
        $this->get(self::URL)->assertOk()->assertSee('Log out');

        $this->post(self::URL . '/logout')->assertRedirect(self::URL . '/login');
        $this->get(self::URL)->assertRedirect(self::URL . '/login');
    }

    #[Test]
    public function changing_the_password_or_the_mode_ends_existing_sessions(): void
    {
        $this->passwordMode();
        $this->login();
        $this->get(self::URL)->assertOk();

        $this->admin(['password_hash' => password_hash('something else entirely', PASSWORD_BCRYPT, ['cost' => 4])]);
        $this->get(self::URL)->assertRedirect(self::URL . '/login');

        $this->passwordMode();
        $this->login();
        $this->admin(['access' => 'users']);
        $this->get(self::URL)->assertForbidden();
    }

    #[Test]
    public function a_plain_text_or_missing_password_is_refused(): void
    {
        $this->passwordMode();
        foreach ([self::PASSWORD, '', null] as $hash) {
            $this->admin(['password_hash' => $hash]);
            $this->login()->assertSessionHasErrors('username');
        }
        $this->passwordMode();
        $this->admin(['username' => null]);
        $this->login('x')->assertSessionHasErrors('username');
        $this->get(self::URL)->assertRedirect(self::URL . '/login');
    }

    #[Test]
    public function login_attempts_are_limited(): void
    {
        $this->passwordMode();
        for ($i = 0; $i < 5; $i++) {
            $this->login('translator', 'wrong');
        }
        $this->login()->assertSessionHasErrors('username');
        $this->get(self::URL)->assertRedirect(self::URL . '/login');

        $this->travel(61)->seconds();
        $this->login()->assertRedirect(self::URL);
    }

    #[Test]
    public function the_password_command_prints_a_working_hash(): void
    {
        $this->artisan('dom-translate:admin-password')
            ->expectsQuestion('Username', 'translator')
            ->expectsQuestion('Password (at least 12 characters)', self::PASSWORD)
            ->expectsQuestion('Repeat the password', self::PASSWORD)
            ->expectsOutputToContain("DOM_TRANSLATE_ADMIN_PASSWORD_HASH='\$2y\$12\$")
            ->assertSuccessful();

        $this->artisan('dom-translate:admin-password')
            ->expectsQuestion('Username', 'translator')
            ->expectsQuestion('Password (at least 12 characters)', 'short')
            ->assertFailed();
    }

    // ---------------------------------------------------------------- editor

    #[Test]
    public function it_searches_phrases_and_translations_per_language(): void
    {
        $this->actAsEditor();
        $this->translation('The water', 'Het water', 'nl');
        $this->translation('Water is wet', 'L&#39;eau mouille', 'fr');
        $this->translation('100% sure', 'Zeker weten', 'nl');

        $this->get(self::URL . '?q=water')->assertSee('Het water')->assertSee('Water is wet')->assertDontSee('Zeker');
        $this->get(self::URL . '?q=water&language=nl')->assertSee('Het water')->assertDontSee('Water is wet');
        $this->get(self::URL . "?q=l'eau")->assertSee("L'eau mouille")->assertDontSee('Het water');
        $this->get(self::URL . '?q=%25')->assertSee('Zeker weten')->assertDontSee('Het water');
        $this->get(self::URL . '?q=_')->assertSee('No translations found');
        $this->get(self::URL . '?q[]=x&page=abc')->assertOk();
    }

    #[Test]
    public function a_correction_is_shown_on_the_site_and_can_be_restored(): void
    {
        $this->actAsEditor();
        $translation = $this->translation('Good morning', 'Goede ochtend');
        $url = self::URL . "/{$translation->id}";

        $this->post("{$url}?q=good&page=2", ['value' => 'Goedemorgen'])->assertRedirect(self::URL . '?q=good&page=2');
        $this->post($url, ['value' => 'Goeiemorgen']);

        $translation->refresh();
        $this->assertSame('Goeiemorgen', $translation->value);
        $this->assertSame('Goede ochtend', $translation->original_value);
        $this->assertSame('user #1', $translation->edited_by);
        $this->assertSame('Goeiemorgen', $this->onSite('Good morning'));
        $this->get(self::URL . '?edited=1')->assertSee('Goeiemorgen')->assertSee('Goede ochtend');

        $this->post("{$url}/restore")->assertRedirect(self::URL);
        $this->assertSame('Goede ochtend', $this->onSite('Good morning'));
        $this->assertNull($translation->refresh()->edited_at);
        $this->get(self::URL . '?edited=1')->assertSee('No translations found');
    }

    #[Test]
    public function unknown_translations_are_not_found(): void
    {
        $this->actAsEditor();

        foreach (['999999', str_repeat('9', 25)] as $id) {
            $this->post(self::URL . "/{$id}", ['value' => 'x'])->assertNotFound();
            $this->post(self::URL . "/{$id}/restore")->assertNotFound();
        }
    }

    #[Test]
    public function saving_without_a_change_does_not_mark_it_as_corrected(): void
    {
        $this->actAsEditor();
        $translation = $this->translation('The water & more', 'L&#39;eau &amp; plus');
        $this->get(self::URL)->assertSee("L'eau & plus");

        $this->post(self::URL . "/{$translation->id}", ['value' => "L'eau & plus"]);
        $this->assertNull($translation->refresh()->edited_at);
        $this->assertSame('L&#39;eau &amp; plus', $translation->value);
    }

    /** @return array<string, array{string}> */
    public static function injections(): array
    {
        return [
            'script' => ['Hallo <script>alert(1)</script>'],
            'image' => ['<img src=x onerror=alert(1)>'],
            'svg' => ['<svg/onload=alert(1)>'],
            'tag closed inside a quote' => ['<img title=">" src=x onerror=alert(1)>'],
            'comment' => ['Hallo <!-- weg'  . ' -->'],
            'closing tag' => ['Hallo </div>'],
            'changed attribute' => ['<b onclick="alert(1)">Hallo</b>'],
        ];
    }

    #[Test]
    #[DataProvider('injections')]
    public function html_that_is_not_in_the_phrase_is_rejected(string $value): void
    {
        $this->actAsEditor();
        foreach (['Hello', '<b>Hello</b>'] as $phrase) {
            $translation = $this->translation($phrase, str_replace('Hello', 'Hallo', $phrase));
            $before = $translation->value;
            $this->post(self::URL . "/{$translation->id}", ['value' => $value])
                ->assertSessionHasErrorsIn('translation' . $translation->id, 'value');
            $this->assertSame($before, $translation->refresh()->value);
            $this->get(self::URL)->assertSee('HTML tags must be the same')->assertDontSee($value, false);
        }
    }

    #[Test]
    public function loose_special_characters_are_encoded(): void
    {
        $this->actAsEditor();
        $translation = $this->translation('Hello', 'Hallo');

        // an unclosed tag, and quotes that would end an HTML attribute
        $this->post(self::URL . "/{$translation->id}", ['value' => 'Hoi" onmouseover=\'x\' <img src=x onerror=alert(1) ']);
        $this->assertDoesNotMatchRegularExpression('/[<>"\']/', $translation->refresh()->value);

        $html = $this->translation('Read <a href="/more">more</a>', 'Lees <a href="/more">meer</a>');
        $this->post(self::URL . "/{$html->id}", ['value' => "Lees nu <a href=\"/more\">foto's</a>"]);
        $this->assertSame('Lees nu <a href="/more">foto&#39;s</a>', $html->refresh()->value);
    }

    #[Test]
    public function a_correction_reaches_visitors_with_a_cached_session(): void
    {
        config(['dom_translate.use_session' => true]);
        $this->actAsEditor();
        $translation = $this->translation('Hello', 'Hallo');
        $this->assertSame('Hallo', $this->onSite('Hello'));

        $this->post(self::URL . "/{$translation->id}", ['value' => 'Hoi']);
        $this->assertSame('Hoi', $this->onSite('Hello'));
    }

    #[Test]
    public function responses_carry_security_headers(): void
    {
        $this->actAsEditor();
        $this->translation('Hello', 'Hallo');
        $response = $this->get(self::URL)->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('name="_token"', $response->getContent());
        $this->assertContains('web', Route::getRoutes()->getByName('dom-translate.admin.update')->gatherMiddleware());
    }

    private function onSite(string $phrase): string
    {
        $this->app->forgetScopedInstances();
        $this->mock(CloudTranslateInterface::class)->shouldNotReceive('cloudTranslate');

        return app(TranslateController::class)->translate($phrase, 'nl', 'en');
    }
}
