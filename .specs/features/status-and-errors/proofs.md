# status-and-errors proofs

**HEAD**: 577e888
**Tree**: clean
**Shell**: /usr/bin/bash -o pipefail
**Result**: 21 pass, 0 fail

| Check | Proof | Result |
| --- | --- | --- |
| STS-01 | `run all` | pass |
| STS-02 | `run all` | pass |
| STS-03 | `run all` | pass |
| STS-04 | `run all` | pass |
| STS-05 | `run all` | pass |
| VOL-01 | `run all` | pass |
| VOL-02 | `run all` | pass |
| VOL-03 | `run all` | pass |
| VOL-04 | `run all` | pass |
| ERR-01 | `run all` | pass |
| ERR-02 | `run all` | pass |
| ERR-03 | `run all` | pass |
| ERR-04 | `run all` | pass |
| ERR-05 | `run all` | pass |
| ERR-06 | `run all` | pass |
| ERR-07 | `run all` | pass |
| ERR-08 | `run all` | pass |
| ERR-09 | `run all` | pass |
| ERR-10 | `run all` | pass |
| Build | `docker compose exec -T app ./vendor/bin/pint --test` | pass |
| Build | `docker compose exec -T app php vendor/bin/phpunit` | pass |

## Output

`Run all` - exit 0

```
#38 /var/www/tests/Feature/ErrorResponsesTest.php(91): Illuminate\\Foundation\\Testing\\TestCase->getJson('/api/__test/cra...')
#39 /var/www/vendor/phpunit/phpunit/src/Framework/TestCase.php(1188): Tests\\Feature\\ErrorResponsesTest->test_err_08_unhandled_exception_hides_details_in_production()
#40 /var/www/vendor/laravel/framework/src/Illuminate/Foundation/Testing/TestCase.php(61): PHPUnit\\Framework\\TestCase->runTest()
#41 /var/www/vendor/phpunit/phpunit/src/Framework/TestCase.php(687): Illuminate\\Foundation\\Testing\\TestCase->runTest()
#42 /var/www/vendor/phpunit/phpunit/src/Framework/TestRunner.php(106): PHPUnit\\Framework\\TestCase->runBare()
#43 /var/www/vendor/phpunit/phpunit/src/Framework/TestCase.php(517): PHPUnit\\Framework\\TestRunner->run(Object(Tests\\Feature\\ErrorResponsesTest))
#44 /var/www/vendor/phpunit/phpunit/src/Framework/TestSuite.php(374): PHPUnit\\Framework\\TestCase->run()
#45 /var/www/vendor/phpunit/phpunit/src/Framework/TestSuite.php(374): PHPUnit\\Framework\\TestSuite->run()
#46 /var/www/vendor/phpunit/phpunit/src/Framework/TestSuite.php(374): PHPUnit\\Framework\\TestSuite->run()
#47 /var/www/vendor/phpunit/phpunit/src/TextUI/TestRunner.php(64): PHPUnit\\Framework\\TestSuite->run()
#48 /var/www/vendor/phpunit/phpunit/src/TextUI/Application.php(204): PHPUnit\\TextUI\\TestRunner->run(Object(PHPUnit\\TextUI\\Configuration\\Configuration), Object(PHPUnit\\Runner\\ResultCache\\DefaultResultCache), Object(PHPUnit\\Framework\\TestSuite))
#49 /var/www/vendor/phpunit/phpunit/phpunit(104): PHPUnit\\TextUI\\Application->run(Array)
#50 /var/www/vendor/bin/phpunit(122): include('/var/www/vendor...')
#51 {main}
"}
```
