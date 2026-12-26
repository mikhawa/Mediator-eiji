<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Yaml\Yaml;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Mesure d'audience Matomo : présente sur le site et le back-office, en production seulement. */
final class MatomoTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const SELECTEUR = 'head script[src*="/matomo"]';

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'catalogue en anglais' => ['/en/instruments'];
        yield 'connexion' => ['/connexion'];
        yield 'tableau de bord admin' => ['/admin'];
        yield 'liste admin' => ['/admin/product'];
    }

    #[DataProvider('pages')]
    public function testMatomoEstChargeUneFoisQuandIlEstActif(string $url): void
    {
        $client = self::createClient();
        if (str_starts_with($url, '/admin')) {
            $client->loginUser(UserFactory::new()->admin()->create());
        }
        self::getContainer()->get('twig')->addGlobal('matomo_enabled', true);

        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, self::SELECTEUR);
    }

    #[DataProvider('pages')]
    public function testMatomoEstAbsentHorsProduction(string $url): void
    {
        $client = self::createClient();
        if (str_starts_with($url, '/admin')) {
            $client->loginUser(UserFactory::new()->admin()->create());
        }

        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists(self::SELECTEUR);
    }

    public function testMatomoEstActiveEnProduction(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 2).'/config/packages/twig.yaml');

        self::assertFalse($config['twig']['globals']['matomo_enabled']);
        self::assertTrue($config['when@prod']['twig']['globals']['matomo_enabled']);
    }
}
