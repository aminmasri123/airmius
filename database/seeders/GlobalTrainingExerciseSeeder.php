<?php

namespace Database\Seeders;

use App\Models\TrainingExercise;
use App\Models\User;
use Illuminate\Database\Seeder;

class GlobalTrainingExerciseSeeder extends Seeder
{
    public function run(): void
    {
        $creatorId = User::query()->orderBy('id')->value('id');
        if (! $creatorId) {
            return;
        }

        foreach (self::definitions() as $definition) {
            TrainingExercise::query()->updateOrCreate(
                [
                    'is_global' => true,
                    'name' => $definition['name'],
                ],
                [
                    ...$definition,
                    'created_by' => $creatorId,
                    'club_id' => null,
                    'team_id' => null,
                    'is_global' => true,
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'name' => 'Kniebeuge (Langhantel / Bodyweight)',
                'sport_type' => 'gym',
                'sport_types' => ['Bodybuilding und Fitness', 'Gym'],
                'category' => 'strength',
                'difficulty' => 'intermediate',
                'original_locale' => 'de',
                'description' => 'Grundübung für Bein-, Gesäß- und Rumpfkraft mit sauberer Technik.',
                'instructions' => "1. Schulterbreit stehen, Fußspitzen leicht nach außen drehen.\n2. Rumpf anspannen, Blick geradeaus, Wirbelsäule neutral halten.\n3. Hüfte kontrolliert nach hinten und unten führen, bis die Oberschenkel mindestens parallel zum Boden sind.\n4. Kraftvoll über den gesamten Fuß wieder in den Stand drücken.",
                'notes' => 'Knie aktiv in Richtung der Fußspitzen führen; Fersen bleiben am Boden.',
                'todos' => ['Warm-up 5–10 Minuten', '3–4 Sätze à 8–10 Wiederholungen', '90–120 Sekunden Pause'],
                'equipment' => ['Langhantel', 'Kurzhanteln', 'kein Equipment'],
                'muscle_groups' => ['Quadrizeps', 'Gesäß', 'Rumpf'],
                'focus_areas' => ['Kraft', 'Stabilität'],
                'explanation_images' => [
                    [
                        'id' => 'global-gym-squat',
                        'path' => 'img/exercises/global-gym-squat.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Neutrale Wirbelsäule und saubere Knieachse in der tiefen Position.', 'alt' => 'Sportler führt eine saubere Kniebeuge mit Langhantel im Fitnessstudio aus'],
                            'en' => ['caption' => 'Neutral spine and aligned knees at the bottom position.', 'alt' => 'Athlete performing a proper barbell back squat in a gym'],
                            'fr' => ['caption' => 'Colonne neutre et genoux alignés en position basse.', 'alt' => 'Sportif effectuant un squat avec barre en salle de sport'],
                            'ar' => ['caption' => 'عمود فقري مستقيم ومحاذاة صحيحة للركبتين في الوضع السفلي.', 'alt' => 'رياضي يؤدي تمرين السكوات بالبار في النادي الرياضي'],
                        ],
                    ],
                    [
                        'id' => 'global-gym-squat-muscles',
                        'path' => 'img/exercises/global-gym-squat-muscles.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Bewegungsablauf & trainierte Muskeln: Quadrizeps, Gesäß und Rumpf.', 'alt' => 'Start- und Endposition der Kniebeuge mit hervorgehobener Bein-, Gesäß- und Rumpfmuskulatur'],
                            'en' => ['caption' => 'Movement path & target muscles: quadriceps, glutes, and core.', 'alt' => 'Start and bottom squat positions highlighting quadriceps, glutes, and core'],
                            'fr' => ['caption' => 'Amplitude et muscles sollicités : quadriceps, fessiers et tronc.', 'alt' => 'Positions de départ et basse du squat avec muscles ciblés mis en évidence'],
                            'ar' => ['caption' => 'مسار الحركة والعضلات المستهدفة: الفخذ الأمامي والأرداف والجذع.', 'alt' => 'وضع البداية والنهاية لتمرين السكوات مع إبراز العضلات المستهدفة'],
                        ],
                    ],
                    [
                        'id' => 'global-gym-squat-form',
                        'path' => 'img/exercises/global-gym-squat-form.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Falsch vs. Richtig: Kein runder Rücken, Knie nicht nach innen, Fersen am Boden.', 'alt' => 'Vergleich falsche und richtige Kniebeugen-Technik mit Haltungslinien'],
                            'en' => ['caption' => 'Wrong vs. Right: Avoid rounded back, knee cave, and lifted heels.', 'alt' => 'Side-by-side comparison of incorrect and correct squat posture'],
                            'fr' => ['caption' => 'Faux vs. Correct : dos droit, genoux alignés et talons posés au sol.', 'alt' => 'Comparaison entre une mauvaise et une bonne exécution du squat'],
                            'ar' => ['caption' => 'خطأ مقابل صحيح: تجنب تقوس الظهر وميل الركبتين للداخل ورفع الكعبين.', 'alt' => 'مقارنة بين الوضعية الخاطئة والصحيحة في تمرين السكوات'],
                        ],
                    ],
                ],
                'translations' => [
                    'en' => [
                        'title' => 'Squat (Barbell / Bodyweight)',
                        'description' => 'Foundational lower-body and core strength exercise with controlled form.',
                        'instructions' => "1. Stand shoulder-width apart with toes slightly turned out.\n2. Brace your core and keep a neutral spine.\n3. Sit hips back and down until thighs reach at least parallel.\n4. Drive smoothly back up through the full foot.",
                        'notes' => 'Track knees over toes and keep heels planted.',
                        'todos' => "5–10 min warm-up\n3–4 sets of 8–10 reps\n90–120s rest",
                    ],
                    'fr' => [
                        'title' => 'Squat (Barre / Poids du corps)',
                        'description' => 'Exercice fondamental de force des jambes, fessiers et gainage.',
                        'instructions' => "1. Pieds largeur d’épaules, pointes légèrement vers l’extérieur.\n2. Gainez le tronc et gardez le dos neutre.\n3. Descendez les hanches jusqu’à la parallèle.\n4. Remontez de manière contrôlée en poussant sur tout le pied.",
                        'notes' => 'Alignez les genoux avec les pointes de pieds, talons au sol.',
                        'todos' => "Échauffement 5–10 min\n3–4 séries de 8–10 répétitions\n90–120s de repos",
                    ],
                    'ar' => [
                        'title' => 'سكوات (بار / وزن الجسم)',
                        'description' => 'تمرين أساسي لتقوية الساقين والأرداف وعضلات الجذع.',
                        'instructions' => "1. قف بمسافة عرض الكتفين مع توجيه أصابع القدمين قليلاً للخارج.\n2. شد الجذع وحافظ على استقامة الظهر.\n3. انزل بالوركين للخلف والأسفل حتى تصبح الفخذان موازيتين للأرض.\n4. ادفع بقوة وثبات للعودة إلى وضع الوقوف.",
                        'notes' => 'حافظ على اتجاه الركبتين مع أصابع القدمين وثبات الكعبين على الأرض.',
                        'todos' => "إحماء 5–10 دقائق\n3–4 مجموعات × 8–10 تكرارات\nراحة 90–120 ثانية",
                    ],
                ],
            ],
            [
                'name' => 'Unterarmstütz (Plank)',
                'sport_type' => 'gym',
                'sport_types' => ['Bodybuilding und Fitness', 'Gym'],
                'category' => 'strength',
                'difficulty' => 'beginner',
                'original_locale' => 'de',
                'description' => 'Isometrische Kernübung für Rumpfstabilität, Haltung und Verletzungsprävention.',
                'instructions' => "1. Unterarme schulterbreit auf der Matte ablegen, Ellenbogen direkt unter den Schultern.\n2. Beine nach hinten ausstrecken und auf den Zehenspitzen abstützen.\n3. Bauch und Gesäß aktiv anspannen, sodass Kopf bis Fersen eine gerade Linie bilden.\n4. Ruhig weiteratmen und Position ohne Hohlkreuz halten.",
                'notes' => 'Lieber sauber und kürzer halten als mit durchhängender Hüfte.',
                'todos' => ['3–4 Sätze à 30–60 Sekunden', '45–60 Sekunden Pause'],
                'equipment' => ['Matte'],
                'muscle_groups' => ['Rumpf', 'Schultern', 'Gesäß'],
                'focus_areas' => ['Stabilität', 'Core'],
                'explanation_images' => [
                    [
                        'id' => 'global-gym-plank',
                        'path' => 'img/exercises/global-gym-plank.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Gerade Körperlinie von Kopf bis Fersen ohne Hohlkreuz.', 'alt' => 'Sportler hält einen sauberen Unterarmstütz auf einer Trainingsmatte'],
                            'en' => ['caption' => 'Straight body line from head to heels with engaged core.', 'alt' => 'Athlete holding a proper forearm plank on a fitness mat'],
                            'fr' => ['caption' => 'Alignement droit de la tête aux talons avec gainage actif.', 'alt' => 'Sportif maintenant une planche sur les avant-bras sur un tapis'],
                            'ar' => ['caption' => 'خط جسم مستقيم من الرأس إلى الكعبين مع شد عضلات البطن.', 'alt' => 'رياضي يؤدي تمرين البلانك على الساعدين فوق بساط التمرين'],
                        ],
                    ],
                    [
                        'id' => 'global-gym-plank-muscles',
                        'path' => 'img/exercises/global-gym-plank-muscles.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Aufbau & trainierte Muskeln: Bauch/Core, Schultern und Gesäß.', 'alt' => 'Übergang in den Unterarmstütz mit hervorgehobener Rumpf-, Schulter- und Gesäßmuskulatur'],
                            'en' => ['caption' => 'Setup & target muscles: core, shoulders, and glutes.', 'alt' => 'Plank setup and hold highlighting abs, shoulders, and glutes'],
                            'fr' => ['caption' => 'Mise en place et muscles sollicités : tronc, épaules et fessiers.', 'alt' => 'Positionnement de la planche avec mise en évidence des muscles ciblés'],
                            'ar' => ['caption' => 'الإعداد والعضلات المستهدفة: عضلات البطن والجذع والكتفين والأرداف.', 'alt' => 'وضع الإعداد والثبات في تمرين البلانك مع إبراز العضلات المستهدفة'],
                        ],
                    ],
                    [
                        'id' => 'global-gym-plank-form',
                        'path' => 'img/exercises/global-gym-plank-form.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Falsch vs. Richtig: Hüfte nicht durchhängen lassen, Rumpf aktiv stabilisieren.', 'alt' => 'Vergleich falsche Hohlkreuz-Haltung und richtige gerade Linie im Unterarmstütz'],
                            'en' => ['caption' => 'Wrong vs. Right: Prevent sagging hips and keep a straight line.', 'alt' => 'Comparison of sagging hips versus straight alignment in forearm plank'],
                            'fr' => ['caption' => 'Faux vs. Correct : éviter de creuser le bas du dos, maintenir une ligne droite.', 'alt' => 'Comparaison entre une mauvaise et une bonne posture de planche'],
                            'ar' => ['caption' => 'خطأ مقابل صحيح: تجنب هبوط الوركين وحافظ على خط جسم مستقيم.', 'alt' => 'مقارنة بين الوضعية الخاطئة والصحيحة في تمرين البلانك'],
                        ],
                    ],
                ],
                'translations' => [
                    'en' => [
                        'title' => 'Forearm Plank',
                        'description' => 'Isometric core exercise for trunk stability, posture, and injury prevention.',
                        'instructions' => "1. Place forearms shoulder-width apart with elbows under shoulders.\n2. Extend legs back onto your toes.\n3. Brace abs and glutes to form a straight line from head to heels.\n4. Breathe steadily without letting the lower back sag.",
                        'notes' => 'Stop the set as soon as hip alignment drops.',
                        'todos' => "3–4 sets of 30–60s\n45–60s rest",
                    ],
                    'fr' => [
                        'title' => 'Planche sur avant-bras',
                        'description' => 'Exercice isométrique de gainage pour la stabilité du tronc et la posture.',
                        'instructions' => "1. Posez les avant-bras largeur d’épaules, coudes sous les épaules.\n2. Tendez les jambes sur la pointe des pieds.\n3. Contractez abdominaux et fessiers pour former une ligne droite.\n4. Respirez calmement sans creuser le bas du dos.",
                        'notes' => 'Privilégiez la qualité d’alignement à la durée.',
                        'todos' => "3–4 séries de 30–60 s\n45–60 s de repos",
                    ],
                    'ar' => [
                        'title' => 'تمرين البلانك على الساعدين',
                        'description' => 'تمرين ثبات أساسي لتقوية الجذع وتحسين القوام والوقاية من الإصابات.',
                        'instructions' => "1. ضع الساعدين بعرض الكتفين مع المرفقين أسفل الكتفين مباشرة.\n2. مد الساقين للخلف وارتكز على أطراف الأصابع.\n3. شد عضلات البطن والأرداف لتشكيل خط مستقيم من الرأس حتى الكعبين.\n4. تنفس بهدوء دون تقوس أسفل الظهر.",
                        'notes' => 'الجودة والاستقامة أهم من إطالة المدة.',
                        'todos' => "3–4 مجموعات × 30–60 ثانية\nراحة 45–60 ثانية",
                    ],
                ],
            ],
            [
                'name' => 'Lauf-ABC: Kniehebelauf (Skippings)',
                'sport_type' => 'laufen',
                'sport_types' => ['Laufen', 'Leichtathletik'],
                'category' => 'warmup',
                'difficulty' => 'beginner',
                'original_locale' => 'de',
                'description' => 'Klassische Lauftechnik- und Aktivierungsübung für Frequenz, Fußabdruck und aufrechte Haltung.',
                'instructions' => "1. Aufrecht stehen, Hüfte leicht gestreckt, Arme im 90°-Winkel anwinkeln.\n2. Im schnellen Wechsel ein Knie aktiv bis auf Hüfthöhe anheben.\n3. Kurz und federnd auf dem Vorfuß landen und direkt wieder abdrücken.\n4. Arme dynamisch gegengleich mitschwingen, 20–30 Meter pro Durchgang.",
                'notes' => 'Nicht ins Hohlkreuz fallen – Fokus auf schnelle Bodenkontakte statt maximaler Vorwärtsgeschwindigkeit.',
                'todos' => ['3–4 Durchgänge à 20–30 m', 'Locker zurücktraben als Pause'],
                'equipment' => ['Laufbahn', 'kein Equipment'],
                'muscle_groups' => ['Hüftbeuger', 'Waden', 'Rumpf'],
                'focus_areas' => ['Technik', 'Koordination'],
                'explanation_images' => [
                    [
                        'id' => 'global-running-skippings',
                        'path' => 'img/exercises/global-running-skippings.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Aufrechte Haltung, aktiver Kniehub und dynamischer Armeinsatz.', 'alt' => 'Läufer führt Kniehebelauf auf einer roten Laufbahn aus'],
                            'en' => ['caption' => 'Upright posture, active knee drive, and rhythmic arm swing.', 'alt' => 'Runner performing high-knee skipping drills on an athletics track'],
                            'fr' => ['caption' => 'Posture droite, montée de genou active et balancier des bras.', 'alt' => 'Coureur effectuant des montées de genoux sur une piste'],
                            'ar' => ['caption' => 'وضعية مستقيمة ورفع نشط للركبة وحركة متناسقة للذراعين.', 'alt' => 'عداء يؤدي تمرين رفع الركبتين على مضمار الجري'],
                        ],
                    ],
                    [
                        'id' => 'global-running-skippings-muscles',
                        'path' => 'img/exercises/global-running-skippings-muscles.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Bewegungsablauf & trainierte Muskeln: Hüftbeuger, Waden und Rumpf.', 'alt' => 'Abdruck- und Kniehubphase beim Kniehebelauf mit markierten Muskelgruppen'],
                            'en' => ['caption' => 'Movement phases & target muscles: hip flexors, calves, and core.', 'alt' => 'Push-off and knee-drive phases highlighting hip flexors, calves, and core'],
                            'fr' => ['caption' => 'Phases du mouvement et muscles ciblés : fléchisseurs de hanche, mollets et tronc.', 'alt' => 'Phases de poussée et de montée de genou avec muscles sollicités'],
                            'ar' => ['caption' => 'مراحل الحركة والعضلات المستهدفة: عضلات الورك والساق والجذع.', 'alt' => 'مرحلة الدفع ورفع الركبة مع إبراز العضلات المستهدفة'],
                        ],
                    ],
                    [
                        'id' => 'global-running-skippings-form',
                        'path' => 'img/exercises/global-running-skippings-form.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Falsch vs. Richtig: Nicht zurücklehnen, Knie aktiv heben, Vorfußkontakt.', 'alt' => 'Vergleich falsche Rücklage und richtige aufrechte Haltung beim Kniehebelauf'],
                            'en' => ['caption' => 'Wrong vs. Right: Stay upright, lift knees to 90°, land on forefoot.', 'alt' => 'Comparison of leaning back versus upright high-knee skipping form'],
                            'fr' => ['caption' => 'Faux vs. Correct : buste droit, genoux à 90° et appui sur l’avant-pied.', 'alt' => 'Comparaison entre mauvaise et bonne posture en montées de genoux'],
                            'ar' => ['caption' => 'خطأ مقابل صحيح: تجنب الميل للخلف، ارفع الركبة بزاوية 90° واهبط على مقدمة القدم.', 'alt' => 'مقارنة بين الوضعية الخاطئة والصحيحة في تمرين رفع الركبتين'],
                        ],
                    ],
                ],
                'translations' => [
                    'en' => [
                        'title' => 'Running Drills: High-Knee Skippings',
                        'description' => 'Essential running mechanics drill for cadence, forefoot stiffness, and upright posture.',
                        'instructions' => "1. Stand tall with arms bent at 90 degrees.\n2. Drive knees briskly to hip height in rapid alternation.\n3. Land lightly on the forefoot with quick ground contact.\n4. Cover 20–30 meters per repetition with relaxed shoulders.",
                        'notes' => 'Avoid leaning back; prioritize quick contacts over forward speed.',
                        'todos' => "3–4 reps of 20–30 m\nEasy jog back recovery",
                    ],
                    'fr' => [
                        'title' => 'Gammes de course : Montées de genoux',
                        'description' => 'Exercice technique clé pour la cadence, la réactivité du pied et la posture.',
                        'instructions' => "1. Tenez-vous droit, bras fléchis à 90°.\n2. Montez activement les genoux à hauteur de hanche.\n3. Posez l’avant-pied avec un contact court et dynamique.\n4. Réalisez 20 à 30 m par passage avec les épaules relâchées.",
                        'notes' => 'Ne basculez pas le buste en arrière ; privilégiez des appuis vifs.',
                        'todos' => "3–4 passages de 20–30 m\nRetour en footing léger",
                    ],
                    'ar' => [
                        'title' => 'تمارين الجري: رفع الركبتين السريع',
                        'description' => 'تمرين تقني أساسي لتحسين تردد الخطوات واستقامة القوام وارتداد القدم.',
                        'instructions' => "1. قف بوضعية مستقيمة مع ثني الذراعين بزاوية 90 درجة.\n2. ارفع الركبتين بالتبادل السريع حتى مستوى الورك.\n3. اهبط بخفة على مقدمة القدم مع تلامس سريع بالأرض.\n4. كرر لمسافة 20–30 متراً في كل جولة مع استرخاء الكتفين.",
                        'notes' => 'تجنب الميل للخلف وركّز على سرعة التلامس بالأرض.',
                        'todos' => "3–4 جولات × 20–30 متر\nالعودة بالهرولة الخفيفة للراحة",
                    ],
                ],
            ],
            [
                'name' => 'Intervalllauf 6 × 400 m',
                'sport_type' => 'laufen',
                'sport_types' => ['Laufen', 'Leichtathletik'],
                'category' => 'endurance',
                'difficulty' => 'intermediate',
                'original_locale' => 'de',
                'description' => 'Tempotraining auf der Bahn oder flacher Strecke zur Verbesserung von VO2max und Laufökonomie.',
                'instructions' => "1. 10–15 Minuten locker einlaufen plus kurze Steigerungsläufe.\n2. 6 × 400 m im kontrolliert schnellen Tempo (ca. 5-km-Wettkampftempo) laufen.\n3. Zwischen jedem Intervall 200 m locker traben oder 90 Sekunden gehen.\n4. Zum Abschluss 10 Minuten ruhig auslaufen.",
                'notes' => 'Erstes Intervall nicht überpacen – alle 6 Durchgänge möglichst gleichmäßig laufen.',
                'todos' => ['10–15 min Einlaufen', '6 × 400 m schnell', '200 m Trabpause', '10 min Auslaufen'],
                'equipment' => ['Laufbahn', 'kein Equipment'],
                'muscle_groups' => ['Beine', 'Waden', 'Herz-Kreislauf'],
                'focus_areas' => ['Ausdauer', 'Schnelligkeit'],
                'explanation_images' => [
                    [
                        'id' => 'global-running-intervals',
                        'path' => 'img/exercises/global-running-intervals.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Gleichmäßiger, kontrollierter Temposchritt auf der Laufbahn.', 'alt' => 'Läufer im dynamischen Intervallschritt auf einer roten Tartanbahn'],
                            'en' => ['caption' => 'Smooth, controlled interval stride on the running track.', 'alt' => 'Runner in a controlled fast interval stride on a red running track'],
                            'fr' => ['caption' => 'Foulée rythmée et contrôlée sur la piste d’athlétisme.', 'alt' => 'Coureur en séance de fractionné sur une piste rouge'],
                            'ar' => ['caption' => 'خطوة جري سريعة ومنتظمة على مضمار ألعاب القوى.', 'alt' => 'عداء يؤدي تمرين الجري المتقطع على مضمار أحمر'],
                        ],
                    ],
                    [
                        'id' => 'global-running-intervals-muscles',
                        'path' => 'img/exercises/global-running-intervals-muscles.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Schrittzyklus & trainierte Muskeln: Oberschenkel, Gesäß und Waden.', 'alt' => 'Lande- und Abdruckphase im Intervalllauf mit markierten Bein- und Gesäßmuskeln'],
                            'en' => ['caption' => 'Stride cycle & target muscles: quadriceps, hamstrings, glutes, and calves.', 'alt' => 'Landing and drive phases of interval running highlighting leg muscles'],
                            'fr' => ['caption' => 'Cycle de foulée et muscles ciblés : cuisses, fessiers et mollets.', 'alt' => 'Phases d’appui et de propulsion du fractionné avec muscles sollicités'],
                            'ar' => ['caption' => 'دورة الخطوة والعضلات المستهدفة: الفخذان والأرداف والساقان.', 'alt' => 'مرحلة الهبوط والدفع في الجري المتقطع مع إبراز العضلات المستهدفة'],
                        ],
                    ],
                ],
                'translations' => [
                    'en' => [
                        'title' => 'Interval Run 6 × 400 m',
                        'description' => 'Track or flat-road speed-endurance workout to improve VO2max and running economy.',
                        'instructions' => "1. Warm up 10–15 minutes easy plus 3 short strides.\n2. Run 6 × 400 m at controlled 5k pace.\n3. Recover with 200 m easy jog or 90 seconds walk between reps.\n4. Finish with 10 minutes easy cooldown.",
                        'notes' => 'Avoid starting too fast; aim for even splits across all 6 reps.',
                        'todos' => "10–15 min warm-up\n6 × 400 m fast\n200 m jog recovery\n10 min cooldown",
                    ],
                    'fr' => [
                        'title' => 'Fractionné 6 × 400 m',
                        'description' => 'Séance de vitesse-endurance pour développer la VMA et l’économie de course.',
                        'instructions' => "1. 10–15 min d’échauffement léger puis quelques accélérations.\n2. Courez 6 × 400 m à allure 5 km maîtrisée.\n3. Récupérez 200 m en footing lent ou 90 s en marchant.\n4. Terminez par 10 min de retour au calme.",
                        'notes' => 'Gardez une allure régulière du premier au dernier 400 m.',
                        'todos' => "10–15 min échauffement\n6 × 400 m rapide\n200 m récup active\n10 min retour au calme",
                    ],
                    'ar' => [
                        'title' => 'جري متقطع 6 × 400 متر',
                        'description' => 'تمرين سرعة وتحمل على المضمار لتحسين الكفاءة الهوائية واقتصاد الجري.',
                        'instructions' => "1. إحماء خفيف لمدة 10–15 دقيقة مع 3 تسارعات قصيرة.\n2. الجري 6 × 400 متر بوتيرة سريعة ومنضبطة.\n3. راحة 200 متر هرولة خفيفة أو 90 ثانية مشي بين الجولات.\n4. تهدئة لمدة 10 دقائق جري خفيف.",
                        'notes' => 'حافظ على وتيرة متوازنة في جميع الجولات الست.',
                        'todos' => "إحماء 10–15 دقيقة\n6 × 400 متر سريع\nراحة 200 متر هرولة\nتهدئة 10 دقائق",
                    ],
                ],
            ],
            [
                'name' => 'Fußball: Hütchen-Slalom & enges Dribbling',
                'sport_type' => 'fussball',
                'sport_types' => ['Fußball'],
                'category' => 'technique',
                'difficulty' => 'beginner',
                'original_locale' => 'de',
                'description' => 'Ballführung auf engem Raum mit Innen- und Außenseite sowie schnellen Richtungswechseln.',
                'instructions' => "1. 6–8 Hütchen im Abstand von ca. 1,5 Metern in einer Linie aufstellen.\n2. Ball eng am Fuß mit vielen kurzen Kontakten durch den Slalom führen.\n3. Durchgänge variieren: nur rechts, nur links, beidfüßig (Innen-/Außenseite).\n4. Nach dem letzten Hütchen sauber beschleunigen und locker zurückführen.",
                'notes' => 'Kopf regelmäßig kurz anheben, um das Umfeld wahrzunehmen – nicht nur auf den Ball schauen.',
                'todos' => ['2 Durchgänge rechts', '2 Durchgänge links', '4 Durchgänge beidfüßig mit Antritt'],
                'equipment' => ['Ball', 'Hütchen'],
                'muscle_groups' => ['Beine', 'Sprunggelenke', 'Rumpf'],
                'focus_areas' => ['Technik', 'Koordination'],
                'explanation_images' => [
                    [
                        'id' => 'global-football-dribbling',
                        'path' => 'img/exercises/global-football-dribbling.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Enge Ballkontakte und tiefer Schwerpunkt um die Hütchen.', 'alt' => 'Fußballspieler dribbelt eng durch orange Hütchen auf dem Rasen'],
                            'en' => ['caption' => 'Close ball control and low center of gravity around the cones.', 'alt' => 'Football player dribbling closely around orange cones on grass'],
                            'fr' => ['caption' => 'Conduite de balle serrée et centre de gravité bas autour des plots.', 'alt' => 'Joueur de football dribblant entre des plots orange sur gazon'],
                            'ar' => ['caption' => 'تحكم قريب بالكرة ومركز ثقل منخفض حول الأقماع.', 'alt' => 'لاعب كرة قدم يراوغ بالكرة بين الأقماع البرتقالية على العشب'],
                        ],
                    ],
                    [
                        'id' => 'global-football-dribbling-muscles',
                        'path' => 'img/exercises/global-football-dribbling-muscles.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Innen-/Außenseite & beanspruchte Muskeln: Oberschenkel, Waden, Sprunggelenk, Rumpf.', 'alt' => 'Richtungswechsel im Slalom-Dribbling mit hervorgehobener Bein- und Rumpfmuskulatur'],
                            'en' => ['caption' => 'Inside/outside cuts & active muscles: thighs, calves, ankles, and core.', 'alt' => 'Cone dribbling directional cuts highlighting lower-body and core muscles'],
                            'fr' => ['caption' => 'Changements de direction et muscles sollicités : cuisses, mollets, chevilles et tronc.', 'alt' => 'Touches intérieur et extérieur autour des plots avec muscles ciblés'],
                            'ar' => ['caption' => 'تغيير الاتجاه والعضلات المستهدفة: الفخذان والساقان والكاحل والجذع.', 'alt' => 'المراوغة بباطن وخارج القدم حول الأقماع مع إبراز العضلات المستهدفة'],
                        ],
                    ],
                ],
                'translations' => [
                    'en' => [
                        'title' => 'Football: Cone Slalom & Close Dribbling',
                        'description' => 'Close-control dribbling using inside and outside of both feet with sharp changes of direction.',
                        'instructions' => "1. Place 6–8 cones 1.5 meters apart in a straight line.\n2. Dribble closely through the slalom using quick, soft touches.\n3. Alternate rounds: right foot only, left foot only, and both feet.\n4. Accelerate smoothly past the final cone.",
                        'notes' => 'Keep your head up intermittently to scan the pitch.',
                        'todos' => "2 reps right foot\n2 reps left foot\n4 reps both feet with burst",
                    ],
                    'fr' => [
                        'title' => 'Football : Slalom plots & dribble serré',
                        'description' => 'Maîtrise du ballon dans les petits espaces avec intérieur et extérieur du pied.',
                        'instructions' => "1. Disposez 6 à 8 plots espacés d’environ 1,5 m.\n2. Conduisez le ballon au plus près avec des touches courtes.\n3. Variez : pied droit, pied gauche, puis deux pieds.\n4. Accélérez franchement après le dernier plot.",
                        'notes' => 'Levez régulièrement la tête pour lire le jeu.',
                        'todos' => "2 passages pied droit\n2 passages pied gauche\n4 passages deux pieds avec accélération",
                    ],
                    'ar' => [
                        'title' => 'كرة القدم: المراوغة المتعرجة بين الأقماع',
                        'description' => 'تحكم قريب بالكرة بباطن وخارج القدم مع تغييرات سريعة في الاتجاه.',
                        'instructions' => "1. ضع 6–8 أقماع بمسافة 1.5 متر بين كل قمع وآخر.\n2. راوغ بالكرة بلمسات قصيرة وقريبة من القدم.\n3. نوّع الجولات: بالقدم اليمنى فقط، باليسرى فقط، ثم بالقدمين معاً.\n4. انطلق بسرعة بعد تجاوز القمع الأخير.",
                        'notes' => 'ارفع رأسك بشكل متكرر لمراقبة الملعب.',
                        'todos' => "جولتان بالقدم اليمنى\nجولتان بالقدم اليسرى\n4 جولات بالقدمين مع تسارع",
                    ],
                ],
            ],
            [
                'name' => 'Fußball: Innenseitenpass & offene Mitnahme',
                'sport_type' => 'fussball',
                'sport_types' => ['Fußball'],
                'category' => 'technique',
                'difficulty' => 'beginner',
                'original_locale' => 'de',
                'description' => 'Präzises Passspiel mit sauberer Körperstellung und erstem Kontakt in die Bewegung.',
                'instructions' => "1. Zwei Hütchen als kleines Passtor (ca. 1,5 m breit) zwischen zwei Spielern auf 10–12 m Distanz aufstellen.\n2. Mit festem Sprunggelenk und Innenseite scharf und flach durch das Tor passen.\n3. Empfänger nimmt den Ball mit dem ersten Kontakt sauber seitlich am Hütchen vorbei mit.\n4. Direkt zurückspielen und Fußseite regelmäßig wechseln.",
                'notes' => 'Standbein neben dem Ball in Passrichtung ausrichten; vor dem Anspiel aktiv entgegenstarten.',
                'todos' => ['3 Minuten flacher Innenseitenpass (2 Kontakte)', '3 Minuten Direktspiel (1 Kontakt)', 'Beidfüßig trainieren'],
                'equipment' => ['Ball', 'Hütchen'],
                'muscle_groups' => ['Beine', 'Adduktoren', 'Rumpf'],
                'focus_areas' => ['Technik', 'Passspiel'],
                'explanation_images' => [
                    [
                        'id' => 'global-football-passing',
                        'path' => 'img/exercises/global-football-passing.jpg',
                        'texts' => [
                            'de' => ['caption' => 'Flacher Innenseitenpass durch das Hütchentor mit offener Stellung.', 'alt' => 'Zwei Fußballspieler üben präzise Innenseitenpässe durch ein Hütchentor auf Rasen'],
                            'en' => ['caption' => 'Crisp inside-of-the-foot pass through the cone gate.', 'alt' => 'Two football players practicing accurate inside-foot passing through a cone gate'],
                            'fr' => ['caption' => 'Passe appuyée de l’intérieur du pied à travers la porte de plots.', 'alt' => 'Deux footballeurs travaillant la passe précise de l’intérieur du pied'],
                            'ar' => ['caption' => 'تمريرة أرضية دقيقة بباطن القدم عبر بوابة الأقماع.', 'alt' => 'لاعبا كرة قدم يتدربان على التمرير الدقيق بباطن القدم عبر بوابة أقماع'],
                        ],
                    ],
                ],
                'translations' => [
                    'en' => [
                        'title' => 'Football: Inside-Foot Passing & First Touch',
                        'description' => 'Crisp ground passing with open body shape and directional first touch.',
                        'instructions' => "1. Set a 1.5 m cone gate between two players 10–12 m apart.\n2. Strike a firm, flat pass through the gate using the inside of the foot.\n3. Receive on the back foot with a clean directional first touch.\n4. Return the pass and alternate both feet regularly.",
                        'notes' => 'Point the standing foot toward the target and lock the ankle.',
                        'todos' => "3 min two-touch passing\n3 min one-touch passing\nTrain both feet",
                    ],
                    'fr' => [
                        'title' => 'Football : Passe intérieur du pied & contrôle orienté',
                        'description' => 'Jeu de passes précis au sol avec prise d’information et contrôle orienté.',
                        'instructions' => "1. Placez une porte de 1,5 m entre deux joueurs distants de 10 à 12 m.\n2. Effectuez une passe ferme à ras de terre de l’intérieur du pied.\n3. Réceptionnez avec un contrôle orienté propre.\n4. Alternez régulièrement pied droit et pied gauche.",
                        'notes' => 'Pied d’appui orienté vers la cible, cheville verrouillée.',
                        'todos' => "3 min en 2 touches\n3 min en 1 touche\nTravail des deux pieds",
                    ],
                    'ar' => [
                        'title' => 'كرة القدم: التمرير بباطن القدم والاستلام الموجه',
                        'description' => 'تمرير أرضي دقيق مع وضعية جسم مفتوحة ولمسة أولى نظيفة في اتجاه اللعب.',
                        'instructions' => "1. ضع بوابة أقماع بعرض 1.5 متر بين لاعبين على مسافة 10–12 متراً.\n2. مرر الكرة بقوة وعلى الأرض بباطن القدم عبر البوابة.\n3. استلم الكرة بلمسة أولى موجهة ونظيفة.\n4. أعد التمرير وبدّل بين القدمين بانتظام.",
                        'notes' => 'وجّه قدم الارتكاز نحو الهدف وثبّت الكاحل عند التمرير.',
                        'todos' => "3 دقائق تمرير بلمستين\n3 دقائق تمرير بلمسة واحدة\nالتدرب بالقدمين",
                    ],
                ],
            ],
        ];
    }
}
