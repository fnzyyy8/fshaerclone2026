<?php

// config/aergas_photos.php - Complete configuration with GAS_IN module

return [
    // File upload limits
    'limits' => [
        'max_bytes' => (int) env('PHOTO_MAX_SIZE_BYTES', 35840 * 1024), // 35MB
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/jpg', 'image/webp', 'application/pdf'],
    ],

    // File naming pattern
    'naming' => [
        'pattern' => env('AERGAS_PHOTO_NAMING', 'reff_slot_ts'),
    ],

    // Approval settings
    'approval' => [
        'cgp' => [
            'revert_window_hours' => (int) env('CGP_REVERT_WINDOW_HOURS', 24), // Time window untuk revert approval (default 24 jam)
            'require_double_approval' => (bool) env('CGP_REQUIRE_DOUBLE_APPROVAL', false), // Butuh 2 CGP approve
            'critical_modules' => ['gas_in'], // Module yang butuh double approval jika enabled
        ],
    ],

    // Module configurations
    'modules' => [

        // ====================== SK MODULE ======================
        'SK' => [
            'min_required_slots' => 4,
            'replace_same_slot' => true,
            'allow_submit_with_warnings' => true,

            'slots' => [

                'pneumatic_start' => [
                    'label' => 'Foto Pneumatic START SK',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'pneumatic_finish' => [
                    'label' => 'Foto Pneumatic FINISH SK',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'valve' => [
                    'label' => 'Foto Valve SK',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'isometrik_scan' => [
                    'label' => 'Scan Isometrik SK (TTD Lengkap)',
                    'accept' => ['image/*', 'application/pdf'],
                    'required' => true,
                ],

            ],

            'score_messages' => [
                'excellent' => 'Foto sangat baik dan memenuhi semua kriteria',
                'good' => 'Foto baik dan dapat diterima',
                'warning' => 'Foto dapat diterima namun ada beberapa elemen yang perlu diperbaiki',
                'poor' => 'Foto masih dapat diproses namun sangat disarankan untuk diperbaiki',
            ],
        ],

        // ====================== SR MODULE ======================
        'SR' => [
            'min_required_slots' => 6,
            'replace_same_slot' => true,
            'allow_submit_with_warnings' => true,

            'slots' => [

                'pneumatic_start' => [
                    'label' => 'Foto Pneumatic START SR',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'pneumatic_finish' => [
                    'label' => 'Foto Pneumatic FINISH SR',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'jenis_tapping' => [
                    'label' => 'Foto Jenis Tapping',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'mgrt' => [
                    'label' => 'Foto MGRT',
                    'accept' => ['image/*'],
                    'required' => true,
                    'requires' => ['no_seri_mgrt'],
                ],

                'pondasi' => [
                    'label' => 'Foto Pondasi',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'isometrik_scan' => [
                    'label' => 'Scan Isometrik SR (TTD Lengkap)',
                    'accept' => ['image/*', 'application/pdf'],
                    'required' => true,
                ],

            ],

            'score_messages' => [
                'excellent' => 'Foto sangat baik dan memenuhi semua kriteria SR',
                'good' => 'Foto baik dan dapat diterima untuk SR',
                'warning' => 'Foto dapat diterima namun ada beberapa elemen yang perlu diperbaiki',
                'poor' => 'Foto masih dapat diproses namun sangat disarankan untuk diperbaiki',
            ],
        ],

        // ====================== GAS_IN MODULE ======================
        'GAS_IN' => [
            'min_required_slots' => 3,
            'replace_same_slot' => true,
            'allow_submit_with_warnings' => true,

            'slots' => [

                'foto_bubble_test' => [
                    'label' => 'Foto Bubble Test (Uji Kebocoran)',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'foto_regulator' => [
                    'label' => 'Foto Regulator Service',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'foto_kompor_menyala' => [
                    'label' => 'Foto Kompor Menyala',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

            ],

            'score_messages' => [
                'excellent' => 'Foto sangat baik dan memenuhi semua kriteria Gas In',
                'good' => 'Foto baik dan dapat diterima untuk Gas In',
                'warning' => 'Foto dapat diterima namun ada beberapa elemen yang perlu diperbaiki',
                'poor' => 'Foto masih dapat diproses namun sangat disarankan untuk diperbaiki',
            ],
        ],

        // ====================== JALUR LOWERING MODULE ======================
        'JALUR_LOWERING' => [
            'min_required_slots' => 2,
            'replace_same_slot' => true,
            'allow_submit_with_warnings' => true,

            'slots' => [
                'foto_evidence_penggelaran_bongkaran' => [
                    'label' => 'Evidence Foto Penggelaran & Bongkaran',
                    'accept' => ['image/*'],
                    'required' => true,
                ],

                'foto_evidence_kedalaman_lowering' => [
                    'label' => 'Evidence Foto Kedalaman Lowering',
                    'accept' => ['image/*'],
                    'required' => true,
                ],
            ],

            'score_messages' => [
                'excellent' => 'Foto evidence lowering sangat baik dan memenuhi semua kriteria',
                'good' => 'Foto evidence lowering baik dan dapat diterima',
                'warning' => 'Foto evidence dapat diterima namun ada beberapa elemen yang perlu diperbaiki',
                'poor' => 'Foto evidence masih dapat diproses namun sangat disarankan untuk diperbaiki',
            ],
        ],

        // ====================== JALUR JOINT MODULE ======================
        'JALUR_JOINT' => [
            'min_required_slots' => 1,
            'replace_same_slot' => true,
            'allow_submit_with_warnings' => true,

            'slots' => [
                'foto_evidence_joint' => [
                    'label' => 'Evidence Foto Joint/Sambungan',
                    'accept' => ['image/*'],
                    'required' => true,
                ],
            ],

            'score_messages' => [
                'excellent' => 'Foto evidence joint sangat baik dan memenuhi semua kriteria',
                'good' => 'Foto evidence joint baik dan dapat diterima',
                'warning' => 'Foto evidence dapat diterima namun ada beberapa elemen yang perlu diperbaiki',
                'poor' => 'Foto evidence masih dapat diproses namun sangat disarankan untuk diperbaiki',
            ],
        ],

    ],

    // Aliases untuk backward compatibility
    'aliases' => [
        'SK' => [
            'foto_pneumatic_start_sk_url' => 'pneumatic_start',
            'foto_pneumatic_finish_sk_url' => 'pneumatic_finish',
            'foto_valve_sk_url' => 'valve',
            'foto_isometrik_scan_sk_url' => 'isometrik_scan',
            'foto_berita_acara_sk_url' => 'berita_acara',
        ],
        'SR' => [
            'foto_pneumatic_start_sr_url' => 'pneumatic_start',
            'foto_pneumatic_finish_sr_url' => 'pneumatic_finish',
            'foto_jenis_tapping_url' => 'jenis_tapping',
            'foto_mgrt_url' => 'mgrt',
            'foto_pondasi_url' => 'pondasi',
            'foto_isometrik_scan_sr_url' => 'isometrik_scan',
        ],
        'GAS_IN' => [
            'ba_gas_in_url' => 'ba_gas_in',
            'foto_bubble_test_sk_url' => 'foto_bubble_test',
            'foto_regulator_url' => 'foto_regulator',
            'foto_kompor_menyala_url' => 'foto_kompor_menyala',
        ],
        'JALUR_LOWERING' => [
            // No aliases needed for now, using direct field names
        ],
        'JALUR_JOINT' => [
            // No aliases needed for now, using direct field names
        ],
    ],
];
