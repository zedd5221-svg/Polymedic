<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Plain-language definitions for each lab test and x-ray, shown to patients
 * on the booking page ("What is this?"). Written for non-medical readers:
 * what it is, then what it is used for.
 *
 * Only fills services whose description is still empty, so anything staff
 * wrote on the Services page is never overwritten. Staff can edit them there.
 */
class SeedServiceDescriptions extends Migration
{
    private const DEFINITIONS = [
        // ---------- Laboratory ----------
        'Blood Typing'              => 'Finds out your blood type (A, B, AB or O, positive or negative). Needed before a blood transfusion, surgery, pregnancy check-ups or blood donation.',
        'Blood Urea Nitrogen'       => 'Measures a waste product in the blood that your kidneys normally remove. Used to check how well your kidneys are working.',
        'Blood Uric Acid'           => 'Measures uric acid, a waste product in the blood. High levels can cause gout (painful, swollen joints) and kidney stones.',
        'Calcium (Ca)'              => 'Measures the calcium in your blood. Calcium keeps bones, muscles, nerves and the heart working properly.',
        'Chloride (Cl)'             => 'Measures chloride, a salt (electrolyte) in the blood. Helps check your body\'s water and acid balance, often with sodium and potassium.',
        'Cholesterol'               => 'Measures the total fat-like substance (cholesterol) in your blood. High levels can raise the risk of heart disease and stroke.',
        'Complete Blood Count (CBC)'=> 'A common blood test that counts your red cells, white cells and platelets. Used to check for infection, anemia (low blood) and general health.',
        'Creatinine'                => 'Measures a waste product from your muscles that the kidneys filter out. Used to check how well your kidneys are working.',
        'ESR'                       => 'Measures how fast red blood cells settle in a tube. A fast rate can be a sign of inflammation or infection somewhere in the body.',
        'Fecalysis'                 => 'A stool (poop) sample test. Used to look for worms, parasites, blood or infection in the stomach and intestines.',
        'FT3'                       => 'Measures the "free", active form of T3, a thyroid hormone. Used with other thyroid tests to check if your thyroid is too active or too slow.',
        'FT4'                       => 'Measures the "free", active form of T4, the main thyroid hormone. Used to check if your thyroid is too active or too slow.',
        'Glucose (RBS/FBS)'         => 'Measures the sugar in your blood. FBS is taken after fasting (usually 8–10 hours, no food); RBS can be taken any time. Used to check for diabetes.',
        'HbA1c'                     => 'Shows your average blood sugar over the past 2–3 months. Used to check for diabetes and to see how well it is controlled. No fasting needed.',
        'HBsAg (Hepatitis B)'       => 'Checks for the Hepatitis B virus, which affects the liver. Often required for work, school or pregnancy check-ups.',
        'HDL / LDL'                 => 'Measures "good" (HDL) and "bad" (LDL) cholesterol. Used to check your risk of heart disease. Fasting is usually needed.',
        'Hematocrit (Hct)'          => 'Measures how much of your blood is made of red blood cells. Used to check for anemia (low blood) or dehydration.',
        'Hemoglobin (Hgb)'          => 'Measures hemoglobin, the part of red blood cells that carries oxygen. Low levels mean anemia, which can make you tired and weak.',
        'HIV (IgG/IgM)'             => 'A screening test for HIV, the virus that weakens the immune system. Results are kept private.',
        'Platelet Count'            => 'Counts platelets, the cells that help your blood clot. Often requested for dengue, easy bruising or bleeding.',
        'Potassium (K)'             => 'Measures potassium, a salt (electrolyte) in the blood. It keeps your heart beat and muscles working normally.',
        'Salmonella typhi IgG/IgM'  => 'Checks for typhoid fever, an infection from contaminated food or water. Usually requested for a long-lasting fever.',
        'Semenanalysis'             => 'Checks a semen sample for the number, shape and movement of sperm. Used for fertility check-ups.',
        'SGOT/AST'                  => 'Measures a liver enzyme (AST) in the blood. High levels can be a sign of liver or muscle problems.',
        'SGPT/ALT'                  => 'Measures a liver enzyme (ALT) in the blood. Used to check the health of your liver.',
        'Sodium (Na)'               => 'Measures sodium (salt) in the blood. Helps check your body\'s water balance, kidneys and blood pressure.',
        'Syphilis (T. pallidum)'    => 'A screening test for syphilis, a sexually transmitted infection. Often part of pregnancy and work check-ups. Results are kept private.',
        'T3'                        => 'Measures T3, a thyroid hormone that controls how your body uses energy. Used to check thyroid problems.',
        'T4'                        => 'Measures T4, the main hormone made by the thyroid gland in your neck. Used to check if your thyroid is too active or too slow.',
        'Triglycerides'             => 'Measures a type of fat in your blood. High levels can raise the risk of heart disease. Fasting is usually needed.',
        'TSH'                       => 'Measures the hormone that tells your thyroid how much to work. Usually the first test for thyroid problems.',
        'Urinalysis'                => 'A urine (pee) sample test. Used to check for urinary tract infection (UTI), kidney problems and diabetes.',

        // ---------- X-ray ----------
        'Abdomen APL/Upright'       => 'X-ray pictures of the belly taken from the front, the side and while standing. Used to check for blockage, gas or stones in the stomach area.',
        'Abdomen Plain'             => 'A basic X-ray picture of the belly (stomach area) while lying down. Used to look at the intestines and check for stones or blockage.',
        'Abdomen Upright Only'      => 'One X-ray picture of the belly taken while standing. Used to check for air or fluid levels that can mean a blockage.',
        'Ankle APL'                 => 'X-ray pictures of the ankle from the front and the side. Used to check for broken bones or injury after a twist or fall.',
        'Arm AP Only'               => 'One X-ray picture of the arm taken from the front. Used to check for broken bones or injury.',
        'Cervical APL'              => 'X-ray pictures of the neck bones (cervical spine) from the front and the side. Used for neck pain, stiffness or injury.',
        'Chest A/P'                 => 'One X-ray picture of the chest taken from the front. Used to check the lungs and heart, for example for pneumonia or TB. Often required for work or school.',
        'Chest APL'                 => 'X-ray pictures of the chest from the front and the side. Gives a fuller view of the lungs and heart than a single picture.',
        'Elbow AP / APL'            => 'X-ray pictures of the elbow from the front (and side). Used to check for broken bones, dislocation or joint problems.',
        'Finger'                    => 'X-ray pictures of one or more fingers. Used to check for broken bones or dislocation.',
        'Foot APL'                  => 'X-ray pictures of the foot from the front and the side. Used to check for broken bones, injury or foot pain.',
        'Forearm AP / APL'          => 'X-ray pictures of the forearm (between the elbow and wrist). Used to check for broken bones after a fall or injury.',
        'Frog Leg/View'             => 'An X-ray of the hips taken with the legs bent out to the sides like a frog. Used to check the hip joints, often in children.',
        'Hand AP/Metacarpal Only'   => 'An X-ray picture of the hand from the front, focusing on the long bones of the palm. Used to check for broken bones.',
        'Hand APL/Oblique/Hand APD' => 'X-ray pictures of the hand from several angles. Used to check for broken bones, arthritis or joint problems.',
        'Humerus AP / APL'          => 'X-ray pictures of the upper arm bone (between shoulder and elbow). Used to check for broken bones.',
        'Knee APL'                  => 'X-ray pictures of the knee from the front and the side. Used for knee pain, swelling, arthritis or injury.',
        'Leg APL/Knee'              => 'X-ray pictures of the lower leg and knee from the front and the side. Used to check for broken bones or injury.',
        'Lumbosacral AP / APL'      => 'X-ray pictures of the lower back and tailbone area. Used for lower back pain or injury.',
        'Lumbosacral APL/Lumbar Vertebrae APL' => 'X-ray pictures of the lower back bones from the front and the side. Used for back pain, slipped bones or injury.',
        'Nasap AP / APL'            => 'X-ray pictures of the nose bones. Used to check for a broken nose after an injury.',
        'Neck/Cervical APL'         => 'X-ray pictures of the neck bones from the front and the side. Used for neck pain, stiffness or injury.',
        'Neck/Cervical APL/Oblique' => 'X-ray pictures of the neck bones from the front, side and angled views. Gives a fuller view for neck pain or nerve problems.',
        'One Foot AP'               => 'One X-ray picture of one foot taken from the front. Used to check for broken bones or injury.',
        'Orbit AP / APL'            => 'X-ray pictures of the bones around the eye. Used after an injury to the face or eye, or to check for metal in the eye.',
        'Paranasal (Water Lateral Cardwell)/PNS' => 'X-ray pictures of the sinuses (air spaces around the nose) from several angles. Used to check for sinusitis.',
        'Paranasal Water Only'      => 'One X-ray picture of the sinuses (air spaces around the nose and cheeks). Used to check for sinusitis or sinus infection.',
        'Pelvis AP / APL'           => 'X-ray pictures of the hip and pelvic bones. Used for hip pain or injury after a fall.',
        'Radius/Ulna AP'            => 'An X-ray picture of the two forearm bones (radius and ulna). Used to check for broken bones.',
        'Shoulder AP / APL'         => 'X-ray pictures of the shoulder. Used for shoulder pain, dislocation or broken bones.',
        'Skull AP / APL'            => 'X-ray pictures of the head bones (skull) from the front and the side. Used after a head injury.',
        'Skull APL/Towner'          => 'X-ray pictures of the skull from the front, side and a special angle for the back of the head. Used after a head injury.',
        'Thoracic Bony Cage/TBC'    => 'X-ray pictures of the ribs and chest bones. Used to check for broken ribs after a fall or chest injury.',
        'Thoracic Vert AP / APL'    => 'X-ray pictures of the middle (upper) back bones. Used for upper back pain or injury.',
        'Thoracolumbar AP / APL'    => 'X-ray pictures of the middle and lower back bones. Used for back pain, curved spine or injury.',
        'Thoracolumbar Spine APL/Thigh' => 'X-ray pictures of the middle-to-lower back bones, plus the thigh. Used for back or thigh pain and injury.',
        'Whole Spine APL'           => 'X-ray pictures of the whole backbone from neck to lower back. Used to check posture and a curved spine (scoliosis).',
        'Wrist AP / APL'            => 'X-ray pictures of the wrist. Used to check for broken bones after a fall on the hand.',
    ];

    public function up()
    {
        foreach (self::DEFINITIONS as $name => $text) {
            $this->db->table('services')
                ->where('service_name', $name)
                ->groupStart()->where('description', null)->orWhere('description', '')->groupEnd()
                ->update(['description' => $text]);
        }
    }

    public function down()
    {
        foreach (self::DEFINITIONS as $name => $text) {
            $this->db->table('services')
                ->where('service_name', $name)
                ->where('description', $text)
                ->update(['description' => null]);
        }
    }
}
