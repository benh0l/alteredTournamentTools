<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;

/**
 * A missing key is shown as is in the email: `|trans|default('...')` never uses the default,
 * because trans returns the key itself.
 */
final class EmailTranslationsTest extends TestCase
{
    #[DataProvider('locales')]
    public function testEveryKeyUsedInEmailsIsTranslated(string $locale): void
    {
        $root = \dirname(__DIR__, 2);
        $catalogue = (new YamlFileLoader())->load($root . '/translations/messages.' . $locale . '.yaml', $locale);
        $files = glob($root . '/templates/emails/*.twig') ?: [];
        $this->assertNotEmpty($files);

        $missing = [];
        foreach ($files as $file) {
            preg_match_all("/'([a-z0-9_]+(?:\.[a-z0-9_]+)+)'\s*(?:\|\s*trans|:)/", (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $key) {
                if (!$catalogue->has($key)) {
                    $missing[] = basename($file) . ': ' . $key;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'fr' => ['fr'];
        yield 'en' => ['en'];
    }
}
