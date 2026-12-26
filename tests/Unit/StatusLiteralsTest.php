<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * nxb-92 (STS-05): ativo/inativo só pelo enum App\Enums\Status. Varre `app/`
 * atrás de número solto numa comparação, num toggle ou num `where` de status.
 * Os padrões são ancorados em `status`, para não pegar código sem relação
 * (ex.: o dígito verificador em CnpjHelper).
 */
class StatusLiteralsTest extends TestCase
{
    private const PATTERNS = [
        'comparação' => '/status\s*(===|!==|==|!=)\s*[0-9]/',
        'toggle' => '/status\s*(===|==)\s*\S+\s*\?\s*[0-9]\s*:\s*[0-9]/',
        'where' => '/status[\'"]\s*,\s*[0-9]/',
    ];

    #[TestDox('STS-05 nenhum arquivo de app/ compara ou atribui status com número solto')]
    public function test_sts_05_app_has_no_bare_status_literals(): void
    {
        $this->assertSame([], $this->offenders(dirname(__DIR__, 2).'/app'));
    }

    #[TestDox('STS-05 a varredura pega cada forma de número solto e ignora o enum')]
    public function test_sts_05_scanner_catches_each_bare_literal_form(): void
    {
        $dir = sys_get_temp_dir().'/status-literals-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/Bad.php', implode("\n", [
            '<?php',
            '$a = $u->status === 1;',
            '$u->status = $u->status === 1 ? 0 : 1;',
            '$q->where(\'roles.status\', 1);',
            '$ok = $u->status === Status::ACTIVE->value;',
            '$d = $d < 2 ? 0 : 11 - $d;',
        ]));

        $found = $this->offenders($dir);

        unlink($dir.'/Bad.php');
        rmdir($dir);

        $this->assertSame(['Bad.php:2', 'Bad.php:3', 'Bad.php:4'], $found);
    }

    /** @return list<string> "arquivo:linha" de cada linha que casa algum padrão */
    private function offenders(string $root): array
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            foreach (file($file->getPathname()) as $i => $line) {
                foreach (self::PATTERNS as $pattern) {
                    if (preg_match($pattern, $line)) {
                        $found[] = substr($file->getPathname(), strlen($root) + 1).':'.($i + 1);
                        break;
                    }
                }
            }
        }

        sort($found);

        return $found;
    }
}
