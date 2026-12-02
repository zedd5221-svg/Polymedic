<?php

/*
 * Full names for tests whose name is an abbreviation, shown to patients
 * next to the short name ("HbA1c (Glycated hemoglobin)") on the landing
 * page and the booking form.
 *
 * Keys are compared without spaces, punctuation or case, so "SGPT/ALT",
 * "SGPT / ALT" and "sgpt-alt" all match. Tests whose name is already plain
 * English (Creatinine, Urinalysis, Finger…) are left out on purpose.
 */

if (! function_exists('service_name_key')) {
    function service_name_key(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($name));
    }
}

if (! function_exists('service_full_name')) {
    function service_full_name(string $name): string
    {
        static $map = null;

        if ($map === null) {
            $front     = 'Front view';
            $frontSide = 'Front and side views';
            $either    = 'Front view, or front and side views';

            $list = [
                // ---------- Laboratory ----------
                'Glucose (RBS/FBS)'          => 'Random / Fasting blood sugar',
                'HbA1c'                      => 'Glycated hemoglobin',
                'HDL / LDL'                  => 'High- and low-density lipoprotein',
                'SGPT/ALT'                   => 'Alanine aminotransferase',
                'SGOT/AST'                   => 'Aspartate aminotransferase',
                'ESR'                        => 'Erythrocyte sedimentation rate',
                'T3'                         => 'Triiodothyronine',
                'T4'                         => 'Thyroxine',
                'FT3'                        => 'Free triiodothyronine',
                'FT4'                        => 'Free thyroxine',
                'TSH'                        => 'Thyroid-stimulating hormone',
                'HBsAg (Hepatitis B)'        => 'Hepatitis B surface antigen',
                'hCG (Pregnancy test)'       => 'Human chorionic gonadotropin',
                'HCV (Pregnancy Test)'       => 'Human chorionic gonadotropin',
                'HIV (IgG/IgM)'              => 'Human immunodeficiency virus antibodies',
                'Salmonella typhi IgG/IgM'   => 'Typhoid fever antibodies',
                'Syphilis (T. pallidum)'     => 'Treponema pallidum',

                // ---------- X-ray (AP = front, L = side) ----------
                'Chest AP'                   => $front,
                'Chest A/P'                  => $front,
                'Chest APL'                  => $frontSide,
                'Cervical APL'               => 'Neck bones, ' . strtolower($frontSide),
                'Neck/Cervical APL'          => 'Neck bones, ' . strtolower($frontSide),
                'Neck/Cervical APL/Oblique'  => 'Neck bones, front, side and angled views',
                'Shoulder AP / APL'          => $either,
                'Humerus AP / APL'           => 'Upper arm bone, ' . strtolower($either),
                'Arm AP only'                => $front,
                'Elbow AP / APL'             => $either,
                'Forearm AP / APL'           => $either,
                'Radius/Ulna AP'             => 'Forearm bones, front view',
                'Wrist AP / APL'             => $either,
                'Hand AP/Metacarpal only'    => 'Front view of the palm bones',
                'Hand AP/Oblique/Hand APD'   => 'Front and angled views',
                'Hand APL/Oblique/Hand APD'  => 'Front, side and angled views',
                'Skull AP / APL'             => $either,
                'Skull APL/Towne'            => 'Front, side and back-of-head views',
                'Skull APL/Towner'           => 'Front, side and back-of-head views',
                'Orbit AP / APL'             => 'Eye socket, ' . strtolower($either),
                'Nasal AP / APL'             => 'Nose bones, ' . strtolower($either),
                'Nasap AP / APL'             => 'Nose bones, ' . strtolower($either),
                'Paranasal (Waters only)'    => 'Sinuses, one face-down view',
                'Paranasal Water Only'       => 'Sinuses, one face-down view',
                'Paranasal (Waters, lateral, Caldwell)/PNS'  => 'Paranasal sinuses, three views',
                'Paranasal (Water Lateral Cardwell)/PNS'     => 'Paranasal sinuses, three views',
                'Thoracic vertebrae AP / APL'=> 'Mid-back bones, ' . strtolower($either),
                'Thoracic Vert AP / APL'     => 'Mid-back bones, ' . strtolower($either),
                'Thoracolumbar AP / APL'     => 'Mid and lower back, ' . strtolower($either),
                'Thoracolumbar spine APL/Thigh' => 'Mid and lower back plus thigh, front and side views',
                'Lumbosacral AP / APL'       => 'Lower back and tailbone, ' . strtolower($either),
                'Lumbosacral APL/Lumbar vertebrae APL' => 'Lower back bones, front and side views',
                'Pelvis AP / APL'            => 'Hip bones, ' . strtolower($either),
                'Whole spine APL'            => 'Whole backbone, front and side views',
                'Leg APL/Knee'               => 'Lower leg and knee, front and side views',
                'Knee APL'                   => $frontSide,
                'One foot AP'                => $front,
                'Foot APL'                   => $frontSide,
                'Ankle APL'                  => $frontSide,
                'Abdomen APL/Upright'        => 'Front and side views, plus one standing',
                'Thoracic bony cage (TBC)'   => null,   // already spelled out
                'Thoracic Bony Cage/TBC'     => 'Ribs and chest bones',
            ];

            $map = [];
            foreach ($list as $short => $full) {
                if ($full !== null) {
                    $map[service_name_key($short)] = $full;
                }
            }
        }

        return $map[service_name_key($name)] ?? '';
    }
}
