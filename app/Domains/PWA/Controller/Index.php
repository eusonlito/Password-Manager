<?php declare(strict_types=1);

namespace App\Domains\PWA\Controller;

use Illuminate\Http\Response;

class Index extends ControllerAbstract
{
    /**
     * @return \Illuminate\Http\Response
     */
    public function __invoke(): Response
    {
        $nonce = base64_encode(random_bytes(24));

        return $this->page('pwa.index', ['nonce' => $nonce])
            ->header('Cache-Control', 'no-store, private')
            ->header('Content-Security-Policy', implode('; ', [
                "default-src 'none'",
                "script-src 'nonce-".$nonce."'",
                "style-src 'nonce-".$nonce."'",
                "connect-src 'self'",
                "img-src 'self'",
                "font-src 'self'",
                "manifest-src 'self'",
                "base-uri 'none'",
                "form-action 'none'",
                "frame-ancestors 'none'",
            ]));
    }
}
