<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeds 100 complete, realistic Barangay Mambaling households (HH-2026-0015 .. HH-2026-0114)
 * with 3 to 8 members per household, normalized addresses across all 14 Mambaling sitios/puroks,
 * consistent age/gender/vulnerability flags & pivot rows, and resident user accounts.
 *
 * Idempotent: skips any household_id that already exists in shared_db.
 */
class HundredCompleteHouseholdsSeeder extends Seeder
{
    public function run(): void
    {
        $conn = DB::connection('mysql_v2');
        $now = Carbon::now();

        // Deterministic PRNG so data is realistic, well-balanced, and reproducible
        mt_srand(20261213);

        // 1. Resolve live lookup IDs from shared_db
        $barangayId = $conn->table('barangays')->where('barangay_name', 'LIKE', '%Mambaling%')->value('barangay_id')
            ?? $conn->table('barangays')->value('barangay_id')
            ?? 396;

        $puroksBySitio = $conn->table('puroks')
            ->join('sitios', 'sitios.sitio_id', '=', 'puroks.sitio_id')
            ->where('sitios.barangay_id', $barangayId)
            ->select('puroks.purok_id', 'puroks.purok_name', 'sitios.sitio_id', 'sitios.sitio_name')
            ->orderBy('sitios.sitio_id')
            ->orderBy('puroks.purok_id')
            ->get()
            ->values();

        if ($puroksBySitio->isEmpty()) {
            throw new \RuntimeException('No sitios/puroks found for Barangay Mambaling.');
        }

        $maleId   = $conn->table('genders')->where('gender_key', 'male')->value('gender_id') ?? 1;
        $femaleId = $conn->table('genders')->where('gender_key', 'female')->value('gender_id') ?? 2;

        $rel = [
            'head'     => $conn->table('relationships')->where('relationship_key', 'head')->value('relationship_id') ?? 1,
            'spouse'   => $conn->table('relationships')->where('relationship_key', 'spouse')->value('relationship_id') ?? 2,
            'partner'  => $conn->table('relationships')->where('relationship_key', 'partner')->value('relationship_id') ?? 7,
            'son'      => $conn->table('relationships')->where('relationship_key', 'son')->value('relationship_id') ?? 8,
            'daughter' => $conn->table('relationships')->where('relationship_key', 'daughter')->value('relationship_id') ?? 9,
            'father'   => $conn->table('relationships')->where('relationship_key', 'father')->value('relationship_id') ?? 14,
            'mother'   => $conn->table('relationships')->where('relationship_key', 'mother')->value('relationship_id') ?? 15,
            'sibling'  => $conn->table('relationships')->where('relationship_key', 'sibling')->value('relationship_id') ?? 5,
            'other'    => $conn->table('relationships')->where('relationship_key', 'other')->value('relationship_id') ?? 6,
        ];

        $civil = [
            'single'    => $conn->table('civil_statuses')->where('status_key', 'single')->value('status_id') ?? 1,
            'married'   => $conn->table('civil_statuses')->where('status_key', 'married')->value('status_id') ?? 2,
            'widowed'   => $conn->table('civil_statuses')->where('status_key', 'widowed')->value('status_id') ?? 3,
            'separated' => $conn->table('civil_statuses')->where('status_key', 'separated')->value('status_id') ?? 4,
        ];

        $vg = [
            'elderly'    => $conn->table('vulnerable_groups')->where('vulnerable_group_key', 'elderly')->value('vulnerable_group_id') ?? 1,
            'children'   => $conn->table('vulnerable_groups')->where('vulnerable_group_key', 'children')->value('vulnerable_group_id') ?? 2,
            'pwd'        => $conn->table('vulnerable_groups')->where('vulnerable_group_key', 'pwd')->value('vulnerable_group_id') ?? 3,
            'pregnant'   => $conn->table('vulnerable_groups')->where('vulnerable_group_key', 'pregnant')->value('vulnerable_group_id') ?? 4,
            'indigenous' => $conn->table('vulnerable_groups')->where('vulnerable_group_key', 'indigenous')->value('vulnerable_group_id') ?? 5,
        ];

        $allOccupations = $conn->table('occupations')->pluck('occuaption_id')->map(fn ($id) => (int) $id)->all();
        $studentOccId = $conn->table('occupations')->whereRaw('LOWER(occupation_name) = ?', ['student'])->value('occuaption_id') ?? 8;
        $naOccId      = $conn->table('occupations')->whereRaw('LOWER(occupation_name) = ?', ['n/a'])->value('occuaption_id') ?? 10;
        $adultOccIds  = array_values(array_filter($allOccupations, fn ($id) => !in_array($id, [(int) $studentOccId, (int) $naOccId], true)));
        if (empty($adultOccIds)) {
            $adultOccIds = $allOccupations ?: [11];
        }

        $edu = [
            'elementary'    => $conn->table('education_levels')->where('education_level_key', 'elementary')->value('education_level_id') ?? 1,
            'high_school'   => $conn->table('education_levels')->where('education_level_key', 'high_school')->value('education_level_id') ?? 2,
            'college'       => $conn->table('education_levels')->where('education_level_key', 'college')->value('education_level_id') ?? 3,
            'post_graduate' => $conn->table('education_levels')->where('education_level_key', 'post_graduate')->value('education_level_id') ?? 4,
            'vocational'    => $conn->table('education_levels')->where('education_level_key', 'vocational')->value('education_level_id') ?? 5,
        ];
        $adultEduIds = array_values($edu);

        $residentRoleId = $conn->table('roles')->where('role_key', 'household_resident')->value('role_id');
        $creatorUserId  = $conn->table('users')->where('username', 'superadmin')->value('user_id')
            ?? $conn->table('users')->value('user_id');

        // Hash default dev password once (bcrypt is slow inside a 100-row loop)
        $defaultPasswordPlain = 'password123';
        $defaultPasswordHash  = Hash::make($defaultPasswordPlain);

        // 2. Realistic Cebuano / Filipino Name & Street Pools
        $lastNames = [
            'Abad', 'Abella', 'Acosta', 'Aguilar', 'Alcantara', 'Alvarez', 'Andrade', 'Aquino', 'Arellano', 'Arias',
            'Bacalso', 'Balbuena', 'Bautista', 'Beltran', 'Benitez', 'Bernal', 'Borromeo', 'Cabahug', 'Cabrera', 'Calderon',
            'Camacho', 'Campos', 'Cano', 'Capistrano', 'Cardenas', 'Castillo', 'Castro', 'Ceballos', 'Ceniza', 'Chavez',
            'Cordero', 'Coronel', 'Cortes', 'Cruz', 'Cuizon', 'Daclan', 'Dagatan', 'Danao', 'David', 'De Guzman',
            'De Leon', 'Del Rosario', 'Dela Pena', 'Diaz', 'Dizon', 'Domingo', 'Enriquez', 'Escobar', 'Espina', 'Esteban',
            'Estrada', 'Evangelista', 'Fajardo', 'Fernandez', 'Ferrer', 'Flores', 'Francisco', 'Fuentes', 'Gallego', 'Garcia',
            'Gomez', 'Gonzaga', 'Gonzales', 'Guevara', 'Gutierrez', 'Hernandez', 'Herrera', 'Ibanez', 'Ignacio', 'Ilagan',
            'Jacinto', 'Javier', 'Jimenez', 'Labrador', 'Lacson', 'Lagman', 'Lao', 'Lara', 'Ledesma', 'Legaspi',
            'Lim', 'Lopez', 'Lorenzo', 'Lozano', 'Luna', 'Mabini', 'Macapagal', 'Magallanes', 'Magsaysay', 'Malinao',
            'Manalo', 'Mendoza', 'Mercado', 'Miranda', 'Molina', 'Morales', 'Navarro', 'Ocampo', 'Olaso', 'Ortega',
        ];

        $maleFirstNames = [
            'Aaron', 'Adrian', 'Aldrin', 'Alexander', 'Allan', 'Alvin', 'Andrei', 'Angelo', 'Anthony', 'Antonio',
            'Arnel', 'Arthur', 'Benito', 'Benjamin', 'Bernard', 'Bryan', 'Caleb', 'Carlo', 'Carlos', 'Cesar',
            'Christian', 'Christopher', 'Clarence', 'Crisanto', 'Daniel', 'Danilo', 'Dante', 'Darius', 'Darwin', 'Dennis',
            'Dominic', 'Edgar', 'Eduardo', 'Edwin', 'Efren', 'Elijah', 'Elmer', 'Emmanuel', 'Enrique', 'Ernesto',
            'Ethan', 'Ferdinand', 'Fernando', 'Francis', 'Francisco', 'Gabriel', 'Gerald', 'Gilbert', 'Glenn', 'Gregorio',
            'Harold', 'Hector', 'Henry', 'Ian', 'Ivan', 'Jacob', 'Jaime', 'James', 'Jan', 'Jared',
            'Jason', 'Jay', 'Jayson', 'Jeffrey', 'Jeremiah', 'Jerome', 'Jesse', 'Jesus', 'Jhon', 'Joel',
            'John Mark', 'John Paul', 'Jonathan', 'Jorge', 'Jose', 'Joseph', 'Joshua', 'Joven', 'Juan', 'Jude',
            'Julius', 'Jun', 'Justin', 'Kenneth', 'Kevin', 'Kyle', 'Lance', 'Lawrence', 'Leo', 'Leonardo',
            'Lester', 'Liam', 'Lorenzo', 'Lucas', 'Luis', 'Manuel', 'Marco', 'Marcus', 'Mario', 'Mark',
            'Marvin', 'Mateo', 'Matthew', 'Melvin', 'Michael', 'Miguel', 'Nathan', 'Neil', 'Nestor', 'Nicholas',
            'Noel', 'Norman', 'Oliver', 'Omar', 'Oscar', 'Paolo', 'Patrick', 'Paul', 'Pedro', 'Peter',
            'Philip', 'Rafael', 'Ramon', 'Randy', 'Raul', 'Raymond', 'Renato', 'Rene', 'Reynaldo', 'Ricardo',
            'Richard', 'Rico', 'Robert', 'Roberto', 'Rodolfo', 'Rodrigo', 'Rogelio', 'Roland', 'Rolando', 'Romeo',
            'Ronald', 'Ronaldo', 'Rory', 'Roy', 'Ruben', 'Ryan', 'Samuel', 'Sebastian', 'Sergio', 'Stephen',
            'Teodoro', 'Timothy', 'Tomas', 'Tristan', 'Vicente', 'Victor', 'Vincent', 'Virgilio', 'Walter', 'Wilfredo',
        ];

        $femaleFirstNames = [
            'Abigail', 'Adela', 'Aileen', 'Aimee', 'Aiza', 'Alana', 'Alexa', 'Alexandra', 'Alicia', 'Althea',
            'Alyssa', 'Amanda', 'Amelia', 'Amparo', 'Ana', 'Analyn', 'Andrea', 'Angela', 'Angelica', 'Angelina',
            'Annaliza', 'Anne', 'Antonette', 'Arlene', 'Ashley', 'Audrey', 'Aurora', 'Beatrice', 'Belen', 'Bernadette',
            'Bianca', 'Brenda', 'Camille', 'Carina', 'Carla', 'Carmela', 'Carmencita', 'Carmen', 'Carol', 'Carolina',
            'Catherine', 'Cecilia', 'Celeste', 'Charlene', 'Charlotte', 'Cherie', 'Cherry', 'Chloe', 'Christina', 'Christine',
            'Claire', 'Clara', 'Clarissa', 'Concepcion', 'Consuelo', 'Corazon', 'Cristina', 'Crystal', 'Cynthia', 'Daisy',
            'Danica', 'Daniela', 'Daphne', 'Darlene', 'Denise', 'Desiree', 'Diana', 'Diane', 'Divine', 'Dolores',
            'Donna', 'Dorothy', 'Edith', 'Edna', 'Eileen', 'Elaine', 'Elena', 'Elisa', 'Elizabeth', 'Ella',
            'Eloisa', 'Elsa', 'Elvira', 'Emilia', 'Emily', 'Emma', 'Erica', 'Erika', 'Erlinda', 'Esperanza',
            'Estela', 'Esther', 'Estrella', 'Eunice', 'Eva', 'Evelyn', 'Faith', 'Fatima', 'Fe', 'Felicia',
            'Fiona', 'Flor', 'Flora', 'Florence', 'Frances', 'Francine', 'Gemma', 'Genevieve', 'Georgia', 'Geraldine',
            'Gina', 'Glenda', 'Gloria', 'Grace', 'Gretchen', 'Hannah', 'Hazel', 'Heidi', 'Helen', 'Helena',
            'Imelda', 'Ina', 'Irene', 'Iris', 'Irma', 'Isabel', 'Isabella', 'Ivy', 'Jacqueline', 'Janelle',
            'Janet', 'Janice', 'Janine', 'Jasmine', 'Jean', 'Jeanette', 'Jennifer', 'Jenny', 'Jessica', 'Jillian',
            'Joan', 'Joanna', 'Jocelyn', 'Jolina', 'Jonalyn', 'Josephine', 'Joy', 'Joyce', 'Jovelyn', 'Judith',
            'Julia', 'Juliana', 'Julie', 'Juliet', 'June', 'Karen', 'Karina', 'Karla', 'Katrina', 'Kayla',
            'Kimberly', 'Kristel', 'Kristine', 'Krystal', 'Kyla', 'Lara', 'Larissa', 'Laura', 'Lea', 'Leah',
            'Leila', 'Leticia', 'Lia', 'Lilia', 'Lilian', 'Lina', 'Linda', 'Liza', 'Lorna', 'Lourdes',
            'Lovely', 'Lucia', 'Lucille', 'Lucy', 'Luisa', 'Lydia', 'Lyn', 'Mabel', 'Madeline', 'Mae',
            'Magdalena', 'Maica', 'Marga', 'Margaret', 'Margarita', 'Maria', 'Marian', 'Mariana', 'Maribel', 'Maricel',
            'Maricon', 'Marie', 'Mariel', 'Marife', 'Marilou', 'Marina', 'Marisol', 'Marissa', 'Marites', 'Marivic',
            'Marjorie', 'Marlene', 'Martha', 'Mary Ann', 'Mary Grace', 'Mary Jane', 'Mary Joy', 'May', 'Melanie', 'Melba',
            'Melinda', 'Melissa', 'Mercedes', 'Meredith', 'Mia', 'Micaela', 'Michelle', 'Mikaela', 'Milagros', 'Mildred',
            'Mina', 'Miriam', 'Mona', 'Monica', 'Myra', 'Myrna', 'Nadia', 'Nadine', 'Nancy', 'Naomi',
            'Natalia', 'Natalie', 'Natasha', 'Nelia', 'Nelly', 'Nena', 'Nida', 'Nina', 'Nora', 'Norma',
            'Ofelia', 'Olga', 'Olivia', 'Ophelia', 'Pamela', 'Patricia', 'Paula', 'Pauline', 'Paz', 'Pearl',
            'Perla', 'Pia', 'Precious', 'Princess', 'Priscilla', 'Queenie', 'Rachel', 'Rachelle', 'Raquel', 'Rebecca',
            'Regina', 'Remedios', 'Rhea', 'Rhoda', 'Rica', 'Rina', 'Rita', 'Riza', 'Rizalina', 'Rochelle',
            'Romina', 'Rona', 'Ronalyn', 'Rosa', 'Rosalie', 'Rosalinda', 'Rosario', 'Rose', 'Rosemarie', 'Rosita',
            'Rowena', 'Roxanne', 'Ruby', 'Ruth', 'Sabrina', 'Sally', 'Samantha', 'Sandra', 'Sara', 'Sarah',
            'Shaira', 'Shaina', 'Shane', 'Shannon', 'Sharon', 'Sheena', 'Sheila', 'Sherry', 'Sheryl', 'Shirley',
            'Sienna', 'Sofia', 'Sonia', 'Sophia', 'Stacy', 'Stella', 'Stephanie', 'Susan', 'Susana', 'Suzanne',
            'Sylvia', 'Tanya', 'Teresa', 'Teresita', 'Tessa', 'Thelma', 'Theresa', 'Tricia', 'Trina', 'Trisha',
            'Valerie', 'Vanessa', 'Veronica', 'Victoria', 'Vilma', 'Violeta', 'Virginia', 'Vivian', 'Wendy', 'Wilma',
            'Yolanda', 'Yvette', 'Yvonne', 'Zenaida', 'Zoe',
        ];

        $streetSuffixes = [
            'St.', 'Rd.', 'Ext.', 'Alley', 'Lane', 'Interior', 'Compound', 'Drive', 'Ave.', 'Block',
        ];

        $landmarks = [
            'Near Mambaling Elementary School',
            'Near Mambaling Barangay Hall',
            'Near Mambaling Public Market',
            'Near San Roque Chapel',
            'Near Mambaling Covered Court',
            'Across Sari-Sari Store',
            'Near N. Bacalso Ave. Corner',
            'Near Mambaling Health Center',
            'Near Mambaling National High School',
            'Near Coastal Footbridge',
            'Beside Basketball Court',
            'Near Multi-Purpose Hall',
        ];

        $religions = [
            'Roman Catholic', 'Roman Catholic', 'Roman Catholic', 'Roman Catholic', 'Roman Catholic',
            'Born Again Christian', 'Iglesia ni Cristo', 'Seventh-day Adventist', 'Baptist', 'Islam',
        ];

        $createdHouseholds = 0;
        $createdMembers = 0;
        $createdUsers = 0;
        $createdVgLinks = 0;

        $conn->transaction(function () use (
            $conn, $now, $barangayId, $puroksBySitio, $maleId, $femaleId, $rel, $civil, $vg,
            $adultOccIds, $studentOccId, $naOccId, $edu, $adultEduIds, $residentRoleId,
            $creatorUserId, $defaultPasswordPlain, $defaultPasswordHash,
            $lastNames, $maleFirstNames, $femaleFirstNames, $streetSuffixes, $landmarks, $religions,
            &$createdHouseholds, &$createdMembers, &$createdUsers, &$createdVgLinks
        ) {
            for ($i = 15; $i <= 114; $i++) {
                $seq = str_pad((string) $i, 4, '0', STR_PAD_LEFT);
                $householdId = "HH-2026-{$seq}";

                if ($conn->table('households')->where('household_id', $householdId)->exists()) {
                    continue;
                }

                $idx = $i - 15; // 0..99
                $surname = $lastNames[$idx % count($lastNames)];
                $maidenSurname = $lastNames[($idx * 7 + 13) % count($lastNames)];
                if ($maidenSurname === $surname) {
                    $maidenSurname = $lastNames[($idx + 3) % count($lastNames)];
                }

                // Distribute across all 50 puroks / 14 sitios of Mambaling
                $geo = $puroksBySitio[$idx % $puroksBySitio->count()];
                $houseNum = (string) (10 + ($idx * 3) + mt_rand(1, 5));
                $streetName = "{$geo->sitio_name} " . $streetSuffixes[$idx % count($streetSuffixes)];
                $isApt = ($idx % 5 === 0) ? 1 : 0;
                $landmark = $landmarks[$idx % count($landmarks)];

                $addressId = $conn->table('addresses')->insertGetId([
                    'street'        => $streetName,
                    'barangay_id'   => $barangayId,
                    'sitio_id'      => $geo->sitio_id,
                    'house_number'  => $houseNum,
                    'purok_id'      => $geo->purok_id,
                    'zipcode_id'    => null,
                    'is_apartment'  => $isApt,
                    'building_name' => $isApt ? "{$geo->sitio_name} Residences" : null,
                    'floor_number'  => $isApt ? (string) (($idx % 3) + 1) . 'F' : null,
                    'unit_number'   => $isApt ? 'Unit ' . (($idx % 8) + 1) : null,
                    'room_number'   => null,
                    'landmark'      => $landmark,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);

                $phoneSuffix = str_pad((string) (500000 + $i), 6, '0', STR_PAD_LEFT);
                $contactNumber = '09171' . $phoneSuffix;
                $emergencyContact = '09189' . $phoneSuffix;
                $religion = $religions[$idx % count($religions)];
                $isIndigenousHh = ($idx % 33 === 0); // ~3% indigenous households

                // Decide household member count strictly between 3 and 8 (well-distributed)
                $memberCount = 3 + (($idx * 5 + mt_rand(0, 5)) % 6); // 3..8

                // Build member profiles for this household
                $membersSpec = [];
                $usedFirstNames = [];
                $pickFirstName = function (int $genderId) use ($maleFirstNames, $femaleFirstNames, &$usedFirstNames): string {
                    $pool = $genderId === $GLOBALS['__seed_male_id'] ? $maleFirstNames : $femaleFirstNames;
                    for ($attempt = 0; $attempt < 20; $attempt++) {
                        $cand = $pool[mt_rand(0, count($pool) - 1)];
                        if (!isset($usedFirstNames[$cand])) {
                            $usedFirstNames[$cand] = true;
                            return $cand;
                        }
                    }
                    return $pool[mt_rand(0, count($pool) - 1)];
                };
                $GLOBALS['__seed_male_id'] = $maleId;

                // Head of Household (Member 1)
                $headGender = ($idx % 4 === 0) ? $femaleId : $maleId; // 75% male head, 25% female head
                $hasSpouse = ($idx % 6 !== 0); // ~83% two-parent/partner households, ~17% single/widowed head
                $headAge = mt_rand(30, 64);
                $headFirst = $pickFirstName($headGender);
                $headCivil = $hasSpouse
                    ? (($idx % 7 === 0) ? $civil['single'] : $civil['married'])
                    : (($idx % 2 === 0) ? $civil['widowed'] : $civil['separated']);

                $membersSpec[] = [
                    'first_name'               => $headFirst,
                    'middle_name'              => $lastNames[($idx * 3 + 5) % count($lastNames)],
                    'last_name'                => $surname,
                    'age'                      => $headAge,
                    'gender_id'                => $headGender,
                    'relationship_id'          => $rel['head'],
                    'is_household_head'        => 1,
                    'can_report_for_household' => 1,
                    'civil_status_id'          => $headCivil,
                    'contact_number'           => $contactNumber,
                    'is_pwd'                   => (mt_rand(1, 100) <= 8) ? 1 : 0,
                    'is_pregnant'              => ($headGender === $femaleId && $headAge <= 42 && mt_rand(1, 100) <= 10) ? 1 : 0,
                ];

                // Spouse / Partner (Member 2, if applicable)
                if ($hasSpouse) {
                    $spouseGender = ($headGender === $maleId) ? $femaleId : $maleId;
                    $spouseAge = max(22, min(68, $headAge + mt_rand(-5, 4)));
                    $spouseIsPartner = ($headCivil === $civil['single']);
                    $membersSpec[] = [
                        'first_name'               => $pickFirstName($spouseGender),
                        'middle_name'              => $maidenSurname,
                        'last_name'                => $surname,
                        'age'                      => $spouseAge,
                        'gender_id'                => $spouseGender,
                        'relationship_id'          => $spouseIsPartner ? $rel['partner'] : $rel['spouse'],
                        'is_household_head'        => 0,
                        'can_report_for_household' => 1,
                        'civil_status_id'          => $spouseIsPartner ? $civil['single'] : $civil['married'],
                        'contact_number'           => '09271' . $phoneSuffix,
                        'is_pwd'                   => (mt_rand(1, 100) <= 7) ? 1 : 0,
                        'is_pregnant'              => ($spouseGender === $femaleId && $spouseAge >= 20 && $spouseAge <= 42 && mt_rand(1, 100) <= 18) ? 1 : 0,
                    ];
                }

                // Optional elderly parent in larger households (~40% chance when memberCount >= 4)
                $remainingSlots = $memberCount - count($membersSpec);
                $includeParent = ($remainingSlots >= 2 && $headAge <= 55 && mt_rand(1, 100) <= 42);
                if ($includeParent) {
                    $parentGender = (mt_rand(0, 1) === 0) ? $femaleId : $maleId;
                    $parentAge = min(86, $headAge + mt_rand(22, 30));
                    $membersSpec[] = [
                        'first_name'               => $pickFirstName($parentGender),
                        'middle_name'              => $lastNames[($idx * 11 + 2) % count($lastNames)],
                        'last_name'                => ($parentGender === $maleId) ? $surname : $maidenSurname,
                        'age'                      => $parentAge,
                        'gender_id'                => $parentGender,
                        'relationship_id'          => ($parentGender === $maleId) ? $rel['father'] : $rel['mother'],
                        'is_household_head'        => 0,
                        'can_report_for_household' => 0,
                        'civil_status_id'          => $civil['widowed'],
                        'contact_number'           => null,
                        'is_pwd'                   => (mt_rand(1, 100) <= 22) ? 1 : 0,
                        'is_pregnant'              => 0,
                    ];
                }

                // Optional sibling / relative in big households (6–8 members, ~35% chance)
                $remainingSlots = $memberCount - count($membersSpec);
                if ($remainingSlots >= 3 && mt_rand(1, 100) <= 35) {
                    $sibGender = (mt_rand(0, 1) === 0) ? $maleId : $femaleId;
                    $sibAge = max(18, min(58, $headAge + mt_rand(-8, 6)));
                    $membersSpec[] = [
                        'first_name'               => $pickFirstName($sibGender),
                        'middle_name'              => $lastNames[($idx * 3 + 5) % count($lastNames)],
                        'last_name'                => $surname,
                        'age'                      => $sibAge,
                        'gender_id'                => $sibGender,
                        'relationship_id'          => (mt_rand(0, 1) === 0) ? $rel['sibling'] : $rel['other'],
                        'is_household_head'        => 0,
                        'can_report_for_household' => 0,
                        'civil_status_id'          => $civil['single'],
                        'contact_number'           => '09391' . $phoneSuffix,
                        'is_pwd'                   => (mt_rand(1, 100) <= 8) ? 1 : 0,
                        'is_pregnant'              => ($sibGender === $femaleId && $sibAge >= 19 && $sibAge <= 38 && mt_rand(1, 100) <= 8) ? 1 : 0,
                    ];
                }

                // Fill remaining slots with children (ordered oldest -> youngest)
                $childrenCount = $memberCount - count($membersSpec);
                $maxChildAge = max(3, min(26, $headAge - 19));
                $childAges = [];
                for ($c = 0; $c < $childrenCount; $c++) {
                    $childAges[] = mt_rand(1, $maxChildAge);
                }
                rsort($childAges);

                foreach ($childAges as $cIdx => $childAge) {
                    $childGender = (mt_rand(0, 1) === 0) ? $maleId : $femaleId;
                    $membersSpec[] = [
                        'first_name'               => $pickFirstName($childGender),
                        'middle_name'              => $maidenSurname,
                        'last_name'                => $surname,
                        'age'                      => $childAge,
                        'gender_id'                => $childGender,
                        'relationship_id'          => ($childGender === $maleId) ? $rel['son'] : $rel['daughter'],
                        'is_household_head'        => 0,
                        'can_report_for_household' => ($childAge >= 18 && $cIdx === 0) ? 1 : 0,
                        'civil_status_id'          => $civil['single'],
                        'contact_number'           => ($childAge >= 16) ? '0955' . str_pad((string) (($i * 10 + $cIdx) % 10000000), 7, '0', STR_PAD_LEFT) : null,
                        'is_pwd'                   => (mt_rand(1, 100) <= 6) ? 1 : 0,
                        'is_pregnant'              => ($childGender === $femaleId && $childAge >= 19 && mt_rand(1, 100) <= 6) ? 1 : 0,
                    ];
                }

                // Household email from head's name
                $emailSlug = Str::lower(preg_replace('/[^a-zA-Z0-9]/', '', $headFirst . $surname));
                $householdEmail = "{$emailSlug}.hh{$seq}@example.com";

                // Insert household
                $conn->table('households')->insert([
                    'household_id'      => $householdId,
                    'household_name'    => "{$surname} Household",
                    'email'             => $householdEmail,
                    'created_by'        => $creatorUserId,
                    'address_id'        => $addressId,
                    'contact_number'    => $contactNumber,
                    'emergency_contact' => $emergencyContact,
                    'login_user_id'     => null,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                    'deleted_at'        => null,
                ]);
                $createdHouseholds++;

                // Insert members & vulnerable group pivots
                $headMemberId = null;
                foreach ($membersSpec as $mIdx => $m) {
                    $memberNum = $mIdx + 1;
                    $memberId = "HM-{$seq}-{$memberNum}";
                    if ($m['is_household_head']) {
                        $headMemberId = $memberId;
                    }

                    $age = (int) $m['age'];
                    $birthDate = $now->copy()
                        ->subYears($age)
                        ->subDays(mt_rand(0, 360))
                        ->toDateString();

                    $isSenior = $age >= 60 ? 1 : 0;
                    $isChild  = $age < 18;
                    $isPwd    = (int) $m['is_pwd'];
                    $isPreg   = ($m['gender_id'] === $femaleId && $age >= 18 && $age <= 45) ? (int) $m['is_pregnant'] : 0;

                    // Realistic occupation & education by age
                    if ($age < 5) {
                        $occId = $naOccId;
                        $eduId = null;
                        $isGrad = 0;
                    } elseif ($age <= 17) {
                        $occId = $studentOccId;
                        $eduId = ($age <= 12) ? $edu['elementary'] : $edu['high_school'];
                        $isGrad = 0;
                    } elseif ($age <= 22 && mt_rand(1, 100) <= 55) {
                        $occId = $studentOccId;
                        $eduId = $edu['college'];
                        $isGrad = 0;
                    } elseif ($age >= 65) {
                        $occId = $naOccId;
                        $eduId = $adultEduIds[mt_rand(0, count($adultEduIds) - 1)];
                        $isGrad = mt_rand(0, 1);
                    } else {
                        $occId = $adultOccIds[mt_rand(0, count($adultOccIds) - 1)];
                        $eduId = $adultEduIds[mt_rand(0, count($adultEduIds) - 1)];
                        $isGrad = mt_rand(0, 1);
                    }

                    $conn->table('household_members')->insert([
                        'member_id'                => $memberId,
                        'household_id'             => $householdId,
                        'first_name'               => $m['first_name'],
                        'middle_name'              => $m['middle_name'],
                        'last_name'                => $m['last_name'],
                        'birth_date'               => $birthDate,
                        'gender_id'                => $m['gender_id'],
                        'relationship_id'          => $m['relationship_id'],
                        'is_household_head'        => $m['is_household_head'],
                        'can_report_for_household' => $m['can_report_for_household'],
                        'contact_number'           => $m['contact_number'],
                        'civil_status_id'          => $m['civil_status_id'],
                        'occupation'               => $occId,
                        'education_level_id'       => $eduId,
                        'is_graduate'              => $isGrad,
                        'is_pwd'                   => $isPwd,
                        'is_senior'                => $isSenior,
                        'is_pregnant'              => $isPreg,
                        'religion'                 => $religion,
                        'created_at'               => $now,
                        'updated_at'               => $now,
                        'deleted_at'               => null,
                    ]);
                    $createdMembers++;

                    // Sync member_vulnerable_groups
                    $vgIds = [];
                    if ($isSenior)       $vgIds[] = $vg['elderly'];
                    if ($isChild)        $vgIds[] = $vg['children'];
                    if ($isPwd)          $vgIds[] = $vg['pwd'];
                    if ($isPreg)         $vgIds[] = $vg['pregnant'];
                    if ($isIndigenousHh) $vgIds[] = $vg['indigenous'];

                    foreach (array_unique($vgIds) as $vgId) {
                        $conn->table('member_vulnerable_groups')->insertOrIgnore([
                            'member_id'           => $memberId,
                            'vulnerable_group_id' => $vgId,
                        ]);
                        $createdVgLinks++;
                    }
                }

                // Create resident user account matching SafeTrack/ResQperation convention
                if ($residentRoleId && $headMemberId) {
                    $username = "hh_2026_{$seq}";
                    if (!$conn->table('users')->where('username', $username)->exists()) {
                        $residentUserId = (string) Str::uuid();
                        $conn->table('users')->insert([
                            'user_id'              => $residentUserId,
                            'first_name'           => $headFirst,
                            'last_name'            => $surname,
                            'username'             => $username,
                            'email'                => $householdEmail,
                            'password'             => $defaultPasswordHash,
                            'role_id'              => $residentRoleId,
                            'contact_number'       => $contactNumber,
                            'household_id'         => $householdId,
                            'member_id'            => $headMemberId,
                            'is_active'            => 1,
                            'must_change_password' => 1,
                            'temp_password'        => $defaultPasswordPlain,
                            'created_at'           => $now,
                            'updated_at'           => $now,
                        ]);
                        $conn->table('households')
                            ->where('household_id', $householdId)
                            ->update(['login_user_id' => $residentUserId]);
                        $createdUsers++;
                    }
                }
            }
        });

        $this->command?->info("Seeded {$createdHouseholds} households, {$createdMembers} members, {$createdUsers} resident accounts, and {$createdVgLinks} vulnerability tags.");
    }
}
