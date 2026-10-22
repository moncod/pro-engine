# ឯកសារប្រគល់គម្រោង TOR2Build Standard v1

**ស្ថានភាព:** បានអនុម័ត
**ភាសា:** ខ្មែរ
**កំណែ ProjectSpec:** 50000000-0000-4000-8000-000000000001
**លេខផ្ទៀងផ្ទាត់កំណែ:** `004c3d1d53ba208dc9150c7a046802ba716d6fc103da9ad045a1f829ace8b8d2`
**គំរូ:** 1.0.0

# ទិដ្ឋភាពទូទៅនៃគម្រោង

## គោលបំណង និងវិសាលភាព

កម្មវិធីវេបអាជីវកម្មគំរូនេះបង្ហាញមូលដ្ឋាន TOR2Build Standard v1។ វាមាន Laravel modular monolith ចំណុចប្រទាក់ Inertia Vue មូលដ្ឋានទិន្នន័យ PostgreSQL ការងារជួររង់ចាំដោយ Redis ភាសាខ្មែរ និងអង់គ្លេស ព្រមទាំងឯកសារដាក់ដំណើរការដែលអាចយកទៅប្រើបាន។

តម្រូវការ: STD-1, STD-5

ឯកសារយោងប្រភព:

- tor2build-standard@1.0.0
- artifact 004c3d1d53ba

# ស្ថាបត្យកម្ម និងម៉ូឌុល

## ព្រំដែនប្រព័ន្ធ

HTTP controller ផ្ទៀងផ្ទាត់ទិន្នន័យ និងសិទ្ធិ រួចប្រគល់ការងារអាជីវកម្មទៅ application action។ ច្រក Web និង API ប្រើច្បាប់ domain ដូចគ្នា។ កូដដែលបានបង្កើតបែងចែកជា backend, web, deployment, documentation និង API collection យ៉ាងច្បាស់។

តម្រូវការ: STD-5

ឯកសារយោងប្រភព:

- generation-manifest.json

# ទិន្នន័យ និងសុចរិតភាព

## គំរូទិន្នន័យ PostgreSQL

PostgreSQL ជាប្រភពទិន្នន័យផ្លូវការ។ Migration បង្កើតតារាងអ្នកប្រើ session cache queue ទិន្នន័យ Pulse សិទ្ធិ audit ខេត្ត និងទ្រព្យសកម្ម ដោយមាន foreign key, index និង unique constraint។ ទិន្នន័យ seed គឺជាទិន្នន័យសិប្បនិម្មិតសម្រាប់ការធ្វើតេស្ត។

តម្រូវការ: STD-8

ឯកសារយោងប្រភព:

- backend/database/migrations

# សុវត្ថិភាព និងសិទ្ធិចូលប្រើ

## ការផ្ទៀងផ្ទាត់ អនុញ្ញាត កំណត់ហេតុ និង MFA

កម្មវិធីវេបប្រើ Laravel session ក្នុងមូលដ្ឋានទិន្នន័យ ការការពារ CSRF policy តួនាទី និងសិទ្ធិ កំណត់ហេតុសុវត្ថិភាព និងការលាក់តម្លៃសម្ងាត់។ តួនាទីសំខាន់ត្រូវចុះឈ្មោះ TOTP MFA បញ្ជាក់កូដប្រាំមួយខ្ទង់ រក្សា recovery code ប្រើបានម្តង និងបំពេញ challenge រាល់ពេលចូលលើកក្រោយ។

តម្រូវការ: STD-6

ឯកសារយោងប្រភព:

- backend/app/Http/Controllers/Web/MfaController.php

# ការដាក់ដំណើរការ និងប្រតិបត្តិការ

## ការដាក់ដំណើរការក្នុងម៉ាស៊ីនផ្ទាល់

Docker Compose ចាប់ផ្តើម PostgreSQL, Redis, PHP-FPM, Nginx, Laravel Horizon, Laravel Pulse និង scheduler។ Horizon គ្រប់គ្រង Redis worker ដែលមានដែនកំណត់ និងកត់ queue metric ខណៈ Pulse រក្សាទិន្នន័យប្រតិបត្តិការក្នុង PostgreSQL។ Dashboard ទាំងពីរទាមទារអ្នកប្រើសកម្មដែលបានចូលប្រព័ន្ធ មានសិទ្ធិ operations.view និងបានបញ្ចប់ MFA សម្រាប់តួនាទីពិសេស។

តម្រូវការ: STD-14

ឯកសារយោងប្រភព:

- compose.yaml
- backend/config/horizon.php
- backend/config/pulse.php
- docs/km/handover.md

# លទ្ធផលផ្ទៀងផ្ទាត់

## ការត្រួតពិនិត្យដែលបានអនុវត្ត

ការដំឡើង dependency តាម lockfile ការពិនិត្យ Composer និង npm ដែលរកមិនឃើញ advisory បញ្ជី dependency/license ពេញលេញ migration និង seed លើ PostgreSQL backend 11 tests និង 80 assertions ការរៀបចំកូដ static analysis TypeScript check frontend test production build ការពិនិត្យ Horizon/Pulse runtime isolated startup និងការដំឡើងឡើងវិញពី source ZIP បានឆ្លងសម្រាប់ artifact revision នេះ។

តម្រូវការ: STD-15, STD-17

ឯកសារយោងប្រភព:

- p10-evidence.json

# ការប្រគល់ និងដែនកំណត់

## ការទទួលខុសត្រូវរបស់អ្នកគ្រប់គ្រង

ត្រូវប្តូរ secret គំរូទាំងអស់ រក្សា production configuration នៅក្រៅ source control តាមដាន Horizon failed job និងសញ្ញា Pulse សាកល្បងការស្តារទិន្នន័យ និងកំណត់ external alert destination មុនប្រើ production។ ឯកសារនេះជាភស្តុតាងផ្ទៀងផ្ទាត់ មិនមែនជាវិញ្ញាបនបត្រសុវត្ថិភាព ឬការទទួលយកដែលបានចុះហត្ថលេខាទេ។

តម្រូវការ: STD-16, STD-18

ឯកសារយោងប្រភព:

- docs/km/handover.md

# ឧបសម្ព័ន្ធតាមដានប្រភព

កំណែប្រភព: 60000000-0000-4000-8000-000000000001
