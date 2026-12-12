<?php

declare(strict_types=1);

namespace Tests\Unit\Docs;

use App\Core\Routing\Router;
use App\Modules\Catalogue\ModeleRepository;
use App\Modules\Contenu\ArticleRepository;
use App\Modules\Contenu\PageRepository;
use App\Modules\Entretien\RendezVousRepository;
use App\Modules\Leads\LeadRepository;
use App\Modules\Media\MediaRepository;
use App\Shared\Enums\Boite;
use App\Shared\Enums\Carburant;
use App\Shared\Enums\CategorieVehicule;
use App\Shared\Enums\EtatArticle;
use App\Shared\Enums\StatutLead;
use App\Shared\Enums\StatutPublication;
use App\Shared\Enums\StatutRendezVous;
use App\Shared\Enums\TypeArticle;
use App\Shared\Enums\TypeIntervention;
use App\Shared\Enums\TypeLead;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Garantit que docs/openapi.json (affiché par Swagger UI) reste fidèle au code :
 * une route ou une valeur ajoutée sans mise à jour de la documentation fait échouer les tests.
 */
final class OpenApiContractTest extends TestCase
{
    /** Routes documentées : l'API des sites + les endpoints JSON du back-office. */
    private const array DOCUMENTED_PREFIXES = ['/api/v1/'];
    private const array DOCUMENTED_ADMIN_JSON = ['GET /leads', 'GET /medias', 'GET /catalogue', 'GET /contenu', 'GET /contenu/pages', 'POST /contenu/apercu', 'GET /entretien'];

    /** @var array<string, mixed> */
    private array $spec;

    protected function setUp(): void
    {
        $json = file_get_contents(dirname(__DIR__, 3) . '/docs/openapi.json');
        self::assertIsString($json);

        $spec = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($spec);

        /** @var array<string, mixed> $spec */
        $this->spec = $spec;
    }

    #[Test]
    public function everyApiRouteIsDocumented(): void
    {
        $router = new Router();

        foreach (['routes/api.php', 'routes/admin.php'] as $file) {
            /** @var callable(Router): void $register */
            $register = require dirname(__DIR__, 3) . '/' . $file;
            $register($router);
        }

        /** @var array<string, array<string, mixed>> $paths */
        $paths = $this->spec['paths'];
        $missing = [];

        foreach ($router->routes() as $route) {
            // « /medias/{id:[0-9a-f]{8}-...} » → « /medias/{id} » (forme OpenAPI)
            $path = (string) preg_replace('/\{(\w+):(?:[^{}]|\{[^{}]*\})*\}/', '{$1}', $route->path);
            $method = $route->methods[0];
            $isDocumented = str_starts_with($path, self::DOCUMENTED_PREFIXES[0])
                || in_array($method . ' ' . $path, self::DOCUMENTED_ADMIN_JSON, true);

            if ($isDocumented && !isset($paths[$path][strtolower($method)])) {
                $missing[] = $method . ' ' . $path;
            }
        }

        self::assertSame([], $missing, 'Routes absentes de docs/openapi.json : ' . implode(', ', $missing));
    }

    #[Test]
    public function enumsMatchTheCode(): void
    {
        /** @var array<string, array<string, mixed>> $schemas */
        $schemas = $this->spec['components']['schemas'];

        self::assertSame(array_column(TypeLead::cases(), 'value'), $schemas['TypeLead']['enum']);
        self::assertSame(array_column(StatutLead::cases(), 'value'), $schemas['StatutLead']['enum']);
        self::assertSame(array_column(CategorieVehicule::cases(), 'value'), $schemas['CategorieVehicule']['enum']);
        self::assertSame(array_column(StatutPublication::cases(), 'value'), $schemas['StatutPublication']['enum']);
        self::assertSame(array_column(Carburant::cases(), 'value'), $schemas['Carburant']['enum']);
        self::assertSame(array_column(Boite::cases(), 'value'), $schemas['Boite']['enum']);
        self::assertSame(array_column(TypeArticle::cases(), 'value'), $schemas['TypeArticle']['enum']);
        self::assertSame(array_column(EtatArticle::cases(), 'value'), $schemas['EtatArticle']['enum']);
        self::assertSame(array_column(TypeIntervention::cases(), 'value'), $schemas['TypeIntervention']['enum']);
        self::assertSame(array_column(StatutRendezVous::cases(), 'value'), $schemas['StatutRendezVous']['enum']);
    }

    #[Test]
    public function sortableColumnsMatchTheWhitelists(): void
    {
        self::assertSame(array_keys(LeadRepository::ORDER_COLUMNS), $this->queryEnum('/leads', 'tri'));
        self::assertSame(array_keys(MediaRepository::ORDER_COLUMNS), $this->queryEnum('/medias', 'tri'));
        self::assertSame(array_keys(ModeleRepository::ORDER_COLUMNS), $this->queryEnum('/catalogue', 'tri'));
        self::assertSame(array_keys(ArticleRepository::ORDER_COLUMNS), $this->queryEnum('/contenu', 'tri'));
        self::assertSame(array_keys(PageRepository::ORDER_COLUMNS), $this->queryEnum('/contenu/pages', 'tri'));
        self::assertSame(array_keys(RendezVousRepository::ORDER_COLUMNS), $this->queryEnum('/entretien', 'tri'));
    }

    /**
     * @return list<string>
     */
    private function queryEnum(string $path, string $name): array
    {
        /** @var list<array<string, mixed>> $parameters */
        $parameters = $this->spec['paths'][$path]['get']['parameters'];

        foreach ($parameters as $parameter) {
            if (($parameter['name'] ?? null) === $name) {
                /** @var list<string> */
                return $parameter['schema']['enum'];
            }
        }

        self::fail(sprintf('Paramètre « %s » absent de %s dans docs/openapi.json.', $name, $path));
    }
}
