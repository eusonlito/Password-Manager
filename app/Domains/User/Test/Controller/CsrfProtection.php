<?php declare(strict_types=1);

namespace App\Domains\User\Test\Controller;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Foundation\Application;
use App\Domains\User\Model\User as Model;
use App\Http\Middleware\PreventRequestForgery;

class CsrfProtection extends ControllerAbstract
{
    /**
     * @return void
     */
    protected function enforceCsrfMiddleware(): void
    {
        $this->app->singleton(PreventRequestForgery::class, static function (Application $app): PreventRequestForgery {
            return new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });
    }

    /**
     * @return void
     */
    public function testSessionCookieIncludesSameSiteLax(): void
    {
        $this->assertSame('lax', config('session.same_site'));

        $response = $this->get(route('user.auth.credentials'));
        $response->assertStatus(200);

        $cookies = $response->headers->getCookies();
        $sessionCookie = null;

        foreach ($cookies as $cookie) {
            if ($cookie->getName() === config('session.cookie')) {
                $sessionCookie = $cookie;
                break;
            }
        }

        $this->assertNotNull($sessionCookie);
        $this->assertSame('lax', strtolower((string)$sessionCookie->getSameSite()));
    }

    /**
     * @return void
     */
    public function testCrossSitePostWithoutCsrfTokenCannotCreateAdmin(): void
    {
        $this->enforceCsrfMiddleware();
        $this->authUserAdmin();

        $response = $this->withHeaders(['Sec-Fetch-Site' => 'cross-site'])->post(route('user.create'), [
            '_action' => 'create',
            'name' => 'Attacker Admin',
            'email' => 'attacker@example.org',
            'password' => 'Password123!',
            'password_enabled' => 1,
            'admin' => 1,
            'enabled' => 1,
            'teams' => [],
        ]);

        $response->assertStatus(419);
        $this->assertNull(Model::where('email', 'attacker@example.org')->first());
    }

    /**
     * @return void
     */
    public function testPostWithValidCsrfTokenCreatesUser(): void
    {
        $this->enforceCsrfMiddleware();
        $this->authUserAdmin();

        $this->get(route('user.create'))->assertStatus(200);
        $token = session()->token();

        $response = $this->withHeaders(['Sec-Fetch-Site' => 'cross-site'])->post(route('user.create'), [
            '_token' => $token,
            '_action' => 'create',
            'name' => 'Legit User',
            'email' => 'legit@example.org',
            'password' => 'Password123!',
            'password_enabled' => 1,
            'admin' => 0,
            'enabled' => 1,
            'teams' => [],
        ]);

        $response->assertStatus(302);
        $this->assertNotNull(Model::where('email', 'legit@example.org')->first());
    }

    /**
     * @return void
     */
    public function testAjaxPostRequiresCsrfHeaderAndAcceptsValidHeader(): void
    {
        $this->enforceCsrfMiddleware();
        $this->authUserAdmin();

        $target = $this->factoryCreate(Model::class);

        $this->get(route('user.index'))->assertStatus(200);
        $token = session()->token();

        $this->withHeaders([
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'Sec-Fetch-Site' => 'cross-site',
        ])->postJson(route('user.update.boolean', [$target->id, 'enabled']))
            ->assertStatus(419)
            ->assertJson(['code' => 419, 'status' => 'csrf_error']);

        $this->withHeaders([
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-CSRF-TOKEN' => $token,
            'Sec-Fetch-Site' => 'cross-site',
        ])->postJson(route('user.update.boolean', [$target->id, 'enabled']))
            ->assertStatus(200);
    }

    /**
     * @return void
     */
    public function testApiRoutesAreExcludedFromCsrfVerification(): void
    {
        $this->enforceCsrfMiddleware();

        foreach ([route('app.api.search'), route('user.api.index')] as $url) {
            $response = $this->withHeaders([
                'Accept' => 'application/json',
                'Sec-Fetch-Site' => 'cross-site',
            ])->postJson($url);

            $this->assertNotSame(419, $response->getStatusCode(), 'API route should not require CSRF token: '.$url);
        }
    }

    /**
     * @return void
     */
    public function testAllBladePostFormsIncludeCsrfToken(): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('views/domains'))
        );

        $postFormsChecked = 0;

        foreach ($iterator as $file) {
            if ($file->isFile() === false || str_ends_with($file->getFilename(), '.blade.php') === false) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());

            if (!preg_match_all('/<form\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*method=["\']post["\'](?:[^>"\']|"[^"]*"|\'[^\']*\')*>(.*?)<\/form>/is', $contents, $matches)) {
                continue;
            }

            foreach ($matches[1] as $formBody) {
                $postFormsChecked++;
                $hasToken = str_contains($formBody, '@csrf') || str_contains($formBody, 'name="_token"');

                $this->assertTrue($hasToken, 'Missing CSRF token in POST form: '.$file->getPathname());
            }
        }

        $this->assertGreaterThanOrEqual(23, $postFormsChecked);
    }
}
