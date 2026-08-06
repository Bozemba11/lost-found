<?php
// ============================================================
// tests/support/WebClient.php — curl client with sessions + CSRF
//
// Minimal browser stand-in: keeps a cookie jar, does not follow
// redirects automatically (callers assert on the 3xx + Location),
// and can pull the csrf_token out of any rendered form.
// ============================================================

declare(strict_types=1);

final class WebClient
{
    /** @var array<string,string> */
    private array $cookies = [];

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $form = []): array
    {
        return $this->request('POST', $path, $form);
    }

    public function request(string $method, string $path, array $form = []): array
    {
        $url = preg_match('#^https?://#', $path) ? $path : HttpServer::base() . $path;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 25,
        ]);

        $jar = [];
        foreach ($this->cookies as $k => $v) {
            $jar[] = "$k=$v";
        }
        if ($jar) {
            curl_setopt($ch, CURLOPT_COOKIE, implode('; ', $jar));
        }

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
        }

        $raw      = curl_exec($ch);
        $err      = curl_error($ch);
        $code     = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $raw = $raw === false ? '' : (string)$raw;
        $head = substr($raw, 0, $headSize);
        $body = substr($raw, $headSize);

        $this->captureCookies($head);

        return ['code' => $code, 'headers' => $head, 'body' => $body, 'error' => $err];
    }

    private function captureCookies(string $head): void
    {
        foreach (explode("\n", $head) as $line) {
            if (preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i', trim($line), $m)) {
                $this->cookies[$m[1]] = $m[2];
            }
        }
    }

    public function csrf(string $html): string
    {
        return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
    }

    public function location(array $response): string
    {
        return preg_match('/^Location:\s*(.+)$/im', $response['headers'], $m) ? trim($m[1]) : '';
    }

    /** Login and confirm we actually reached the role home page. */
    public function login(string $email, string $password): bool
    {
        $page = $this->get('/auth/login.php');
        $tok  = $this->csrf($page['body']);
        if ($tok === '') {
            return false;
        }
        $r = $this->post('/auth/login.php', [
            'csrf_token' => $tok,
            'email'      => $email,
            'password'   => $password,
            'redirect'   => '',
        ]);
        $loc = $this->location($r);
        return $r['code'] === 302 && str_contains($loc, '/dashboard.php');
    }
}