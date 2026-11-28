-- Banco exclusivo dos testes do PHPUnit (phpunit.xml: DB_DATABASE=noxus_testing).
-- O RefreshDatabase recria as tabelas a cada execução, então os testes nunca
-- tocam no banco de desenvolvimento. O MySQL executa este arquivo apenas na
-- primeira inicialização (volume de dados vazio); em instalações existentes,
-- crie o banco com o comando indicado no README.
CREATE DATABASE IF NOT EXISTS `noxus_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
