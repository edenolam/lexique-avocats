<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Infrastructure\Http\Controller\PublicDirectoryController;
use App\Presentation\Http\LawyerUrl;
use App\Presentation\Http\Request;
use PDO;
use PHPUnit\Framework\TestCase;

final class DirectoryTest extends TestCase
{
    public function testPublishedLinksAndCanonicalPagination(): void
    {
        $app = new PDO('sqlite::memory:');
        $app->exec("CREATE TABLE lawyers(id INTEGER PRIMARY KEY,first_name,last_name,bar_name,city,postal_code,status);
            CREATE TABLE specialties(id,name);
            CREATE TABLE lawyer_specialties(lawyer_id,specialty_id);
            INSERT INTO specialties VALUES(1,'Droit pénal')");
        for ($i = 1; $i <= 52; $i++) {
            $status = $i === 52 ? 'draft' : 'published';
            $app->exec("INSERT INTO lawyers VALUES($i,'Anne','Test','Lyon','Lyon','69001','$status');
                INSERT INTO lawyer_specialties VALUES($i,1)");
        }
        $controller = new PublicDirectoryController($app, '');
        $path = '/avocats/lyon/droit-penal';
        foreach (['/avocats/lyon', '/avocats/droit-penal'] as $parent) {
            $page = $controller->browse(new Request('GET', $parent));
            self::assertStringContainsString('href="' . $path . '"', $page->body);
        }
        foreach ([$path, '/barreaux/lyon'] as $url) {
            $response = $controller->browse(new Request('GET', $url, query: ['page' => '2']));
            self::assertSame(200, $response->status);
            self::assertStringContainsString('href="/avocats/anne-test-lyon-p51"', $response->body);
            self::assertStringNotContainsString('-p52"', $response->body);
            self::assertStringContainsString(LawyerUrl::ORIGIN . $url . '?page=2', $response->body);
        }
        self::assertStringContainsString($path . '?page=2', $controller->pages(new Request('GET', '/'))->body);
        self::assertSame($path, $controller->browse(new Request('GET', $path, query: ['page' => '1']))->headers['Location']);
        foreach (['0', '3', 'abc', ['2']] as $invalid) {
            self::assertSame(404, $controller->browse(new Request('GET', $path, query: ['page' => $invalid]))->status);
        }
        self::assertSame(404, $controller->browse(new Request('GET', '/avocats/lyon/droit-fiscal'))->status);
    }
}
