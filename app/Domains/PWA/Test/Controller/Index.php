<?php declare(strict_types=1);

namespace App\Domains\PWA\Test\Controller;

class Index extends ControllerAbstract
{
    /**
     * @var string
     */
    protected string $route = 'pwa.index';

    /**
     * @return void
     */
    public function testGetUnauthorizedFail(): void
    {
        $this->get($this->route())
            ->assertStatus(200)
            ->assertViewIs('domains.pwa.index');
    }

    /**
     * @return void
     */
    public function testPostUnauthorizedFail(): void
    {
        $this->post($this->route())
            ->assertStatus(405);
    }

    /**
     * @return void
     */
    public function testGetMineSuccess(): void
    {
        $this->authUser();

        $this->get($this->route())
            ->assertStatus(200)
            ->assertViewIs('domains.pwa.index');
    }

    public function testPageUsesFreshNoncesAndRestrictsRequestsToItsOrigin(): void
    {
        $response = $this->get($this->route())->assertOk();
        $policy = (string)$response->headers->get('Content-Security-Policy');
        $nonce = $response->viewData('nonce');

        $this->assertNotEmpty($nonce);
        $this->assertStringContainsString("default-src 'none'", $policy);
        $this->assertStringContainsString("connect-src 'self'", $policy);
        $this->assertStringContainsString("script-src 'nonce-".$nonce."'", $policy);
        $this->assertStringContainsString("style-src 'nonce-".$nonce."'", $policy);
        $this->assertStringNotContainsString('unsafe-inline', $policy);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $response->assertSee('<script nonce="'.$nonce.'">', false)
            ->assertSee('<style nonce="'.$nonce.'">', false);

        $this->assertNotSame($nonce, $this->get($this->route())->assertOk()->viewData('nonce'));
    }

    public function testPageUsesTextForApiDataAndDoesNotPersistKeys(): void
    {
        $this->get($this->route())->assertOk()
            ->assertSee('.textContent = item.name', false)
            ->assertSee('document.createTextNode(message)', false)
            ->assertDontSee('innerHTML', false)
            ->assertDontSee('insertAdjacentHTML', false)
            ->assertDontSee('localStorage.setItem', false)
            ->assertDontSee('sessionStorage.setItem', false)
            ->assertSee("localStorage.removeItem('credentials')", false);
    }
}
