# ឯកសារប្រគល់ {{PROJECT_NAME}}

ស្ថានភាព៖ ឯកសារគោលដែលបានបង្កើតដោយប្រព័ន្ធ។ ផ្នែកដែលសម្គាល់ថា **មិនទាន់បានអនុវត្ត** ត្រូវការភស្តុតាងពីម្ចាស់ deployment មុនអនុម័តប្រើប្រាស់ production។

## វិសាលភាព និងលក្ខខណ្ឌទទួលយក

ប្រព័ន្ធគាំទ្រការចូលប្រើដោយ session, ភាសាខ្មែរ/អង់គ្លេស, ការគ្រប់គ្រងទ្រព្យសកម្មតាមដែនខេត្ត, ការបង្កើត/កែប្រែ, ស្វែងរក, pagination, JSON API មាន version និង security audit។ តេស្តនៅ `backend/tests/Feature` ផ្ទៀងផ្ទាត់អាកប្បកិរិយាសំខាន់ៗ ហើយ `generation-manifest.json` រក្សាទុក requirement និង configuration ដែលបានអនុម័ត។

## ស្ថាបត្យកម្ម និងព្រំដែនម៉ូឌុល

Laravel 13 ជា modular monolith។ Web និង `/api/v1` ប្រើ action ដូចគ្នានៅ `app/Domain/Assets`។ Form Request ផ្ទៀងផ្ទាត់ទិន្នន័យ, Policy គ្រប់គ្រងសិទ្ធិតាម record, PostgreSQL រក្សាទិន្នន័យ និង Inertia បង្ហាញ Vue 3/TypeScript។ Frontend មិនចម្លង business rule ឬ authorization ទេ។

## ERD និងវចនានុក្រមទិន្នន័យ

- `provinces`: UUID, `code` មិនស្ទួន និងឈ្មោះ។
- `users`: UUID, ខេត្តដែលអាចចូលប្រើ, email មិនស្ទួន, password បាន hash និងស្ថានភាព active។
- `assets`: UUID, province FK, asset code មិនស្ទួន, ឈ្មោះ, ពិពណ៌នា និងថ្ងៃទទួលបាន។
- តារាង role/permission, activity, token, session, cache, queue និង migration គាំទ្រមុខងារប្រព័ន្ធ។

ទំនាក់ទំនង៖ `provinces 1—* users` និង `provinces 1—* assets`។ Foreign key ការពារកុំឲ្យលុបទិន្នន័យមេដែលនៅមានទិន្នន័យយោង។

## API និង Bruno collection

OpenAPI 3 ស្ថិតនៅ `backend/openapi.json` និង Bruno collection ស្ថិតនៅ `bruno/`។ API ទាំងអស់ប្រើ prefix `/api/v1` និង session ឬ Sanctum token តាមករណីអនុញ្ញាត។ កុំរក្សា production token ក្នុង collection។

## ដំណើរការនៅ local

1. ចម្លង `.env.example` ទៅ `.env`, ប្តូរ database password ហើយបង្កើត `APP_KEY` ដោយ `docker compose run --rm app php artisan key:generate --show` រួចដាក់តម្លៃទៅ `.env`។
2. រត់ `docker compose build`។
3. រត់ `docker compose up -d postgres redis app web horizon pulse scheduler`។
4. រត់ `docker compose exec app php artisan migrate --force` ហើយបង្កើត user ពិត; គណនី seed គឺសម្រាប់ development ប៉ុណ្ណោះ។
5. បើក `http://localhost:8080`។

Horizon គ្រប់គ្រង Redis queue, Pulse កត់ត្រាទិន្នន័យប្រតិបត្តិការក្នុង PostgreSQL ហើយ scheduler រក្សាទុក Horizon snapshot និងអនុវត្តការសម្អាតតាមអាយុកាល។ Dashboard `/horizon` និង `/pulse` អនុញ្ញាតតែអ្នកប្រើសកម្មដែលមានសិទ្ធិ `operations.view` និងបានបញ្ចប់ MFA សម្រាប់តួនាទីពិសេស។

Production ត្រូវមាន TLS, `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, secret manager និងបិទការចូល PostgreSQL/Redis ពីសាធារណៈ។ **មិនទាន់បានអនុវត្ត៖** production deployment, TLS/DNS, external monitoring, object storage និង signed acceptance។

## ការគ្រប់គ្រង និងការប្រើប្រាស់

Admin ត្រូវផ្ដល់ role និងខេត្តតាមគោលការណ៍សិទ្ធិតិចបំផុត។ ត្រូវ deactivate គណនី ដើម្បីរក្សាអត្តសញ្ញាណក្នុង audit។ User អាចចូលប្រព័ន្ធ ប្តូរភាសា ស្វែងរក និងកែទ្រព្យសកម្មក្នុងដែនសិទ្ធិរបស់ខ្លួន។ ការស្នើ record ពីខេត្តផ្សេងដោយ ID ផ្ទាល់នឹងទទួលលទ្ធផលថារកមិនឃើញ។

## Backup, restore និងស្ដារគ្រោះមហន្តរាយ

ប្រើ `pg_dump` និងអ៊ិនគ្រីបដោយ key ដែលម្ចាស់ deployment គ្រប់គ្រង។ កត់ revision, migration level និងបញ្ជី secret ដែលត្រូវការ ដាច់ពី backup។ Restore ទៅ PostgreSQL ដាច់ដោយឡែក រត់ integrity check និង acceptance tests ហើយផ្ទៀងផ្ទាត់ចំនួន record មុន cutover។ ម្ចាស់ប្រព័ន្ធត្រូវកំណត់ retention, RPO និង RTO។ **មិនទាន់បានអនុវត្ត៖** production backup/restore drill។

## សុវត្ថិភាព និងរបាយការណ៍តេស្ត

បានអនុវត្ត encrypted session, CSRF, hashed password, active-account check, Policy, bounded pagination, rate limit, CSP/security headers, audit ដែល hash login identifier និង TOTP MFA សម្រាប់ privileged role។ ការចុះឈ្មោះ MFA រក្សា secret ជាទិន្នន័យ encrypted ទាមទារកូដប្រាំមួយខ្ទង់ត្រឹមត្រូវ ផ្តល់ recovery code ប្រើបានម្តងចំនួនប្រាំបីដែលរក្សាជា hash និងទាមទារ challenge រាល់ពេលចូលលើកក្រោយ។ Infrastructure encryption, vulnerability decision, គោលការណ៍ឧបករណ៍ authenticator និង penetration test ខាងក្រៅ នៅតែត្រូវការភស្តុតាង deployment។

Migration ត្រូវបន្តទៅមុខក្រោយ release; `migrate:fresh` ប្រើតែ disposable validation data។ P10 ត្រូវកត់ locked installs, PostgreSQL migration/seed, backend tests, Pint, PHPStan, frontend checks/build, authenticated HTTP workflow និងការដំឡើង source export ដាច់ដោយឡែក។ ឯកសារនេះពិពណ៌នាភស្តុតាងដែលត្រូវការ ប៉ុន្តែមិនអះអាងថាវាបានឆ្លងកាត់ដោយខ្លួនឯងទេ។
