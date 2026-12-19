<?php
declare(strict_types=1);

/**
 * Cadastro oficial completo de referência de bairros e regiões administrativas
 * do Município de Vitória/ES (divisão oficial PMV / IBGE), com coordenadas aproximadas de referência.
 *
 * Contém apenas a malha nominal oficial do município — nenhum dado operacional fictício.
 *
 * @return array<int, array{nome: string, regiao: string, lat: float, lng: float}>
 */
return [
    // Região 1 — Centro
    ['nome' => 'Centro',                  'regiao' => 'Centro',          'lat' => -20.3204, 'lng' => -40.3381],
    ['nome' => 'Do Moscoso',              'regiao' => 'Centro',          'lat' => -20.3156, 'lng' => -40.3480],
    ['nome' => 'Fonte Grande',            'regiao' => 'Centro',          'lat' => -20.3145, 'lng' => -40.3408],
    ['nome' => 'Ilha do Príncipe',        'regiao' => 'Centro',          'lat' => -20.3210, 'lng' => -40.3510],
    ['nome' => 'Parque Moscoso',          'regiao' => 'Centro',          'lat' => -20.3205, 'lng' => -40.3442],
    ['nome' => 'Piedade',                 'regiao' => 'Centro',          'lat' => -20.3154, 'lng' => -40.3435],
    ['nome' => 'Santa Clara',             'regiao' => 'Centro',          'lat' => -20.3168, 'lng' => -40.3372],
    ['nome' => 'Vila Rubim',              'regiao' => 'Centro',          'lat' => -20.3215, 'lng' => -40.3478],

    // Região 2 — Santo Antônio
    ['nome' => 'Alagoano',                'regiao' => 'Santo Antônio',   'lat' => -20.3150, 'lng' => -40.3490],
    ['nome' => 'Ariovaldo Favalessa',     'regiao' => 'Santo Antônio',   'lat' => -20.3125, 'lng' => -40.3532],
    ['nome' => 'Bela Vista',              'regiao' => 'Santo Antônio',   'lat' => -20.3048, 'lng' => -40.3522],
    ['nome' => 'Caratoíra',               'regiao' => 'Santo Antônio',   'lat' => -20.3156, 'lng' => -40.3512],
    ['nome' => 'Do Cabral',               'regiao' => 'Santo Antônio',   'lat' => -20.3170, 'lng' => -40.3465],
    ['nome' => 'Do Quadro',               'regiao' => 'Santo Antônio',   'lat' => -20.3175, 'lng' => -40.3498],
    ['nome' => 'Estrelinha',              'regiao' => 'Santo Antônio',   'lat' => -20.3016, 'lng' => -40.3458],
    ['nome' => 'Grande Vitória',          'regiao' => 'Santo Antônio',   'lat' => -20.2988, 'lng' => -40.3474],
    ['nome' => 'Inhanguetá',              'regiao' => 'Santo Antônio',   'lat' => -20.2995, 'lng' => -40.3541],
    ['nome' => 'Mário Cypreste',          'regiao' => 'Santo Antônio',   'lat' => -20.3188, 'lng' => -40.3558],
    ['nome' => 'Santa Tereza',            'regiao' => 'Santo Antônio',   'lat' => -20.3112, 'lng' => -40.3455],
    ['nome' => 'Santo Antônio',           'regiao' => 'Santo Antônio',   'lat' => -20.3121, 'lng' => -40.3568],
    ['nome' => 'Universitário',           'regiao' => 'Santo Antônio',   'lat' => -20.2958, 'lng' => -40.3510],

    // Região 3 — Jucutuquara
    ['nome' => 'Bento Ferreira',          'regiao' => 'Jucutuquara',     'lat' => -20.3165, 'lng' => -40.3045],
    ['nome' => 'Consolação',              'regiao' => 'Jucutuquara',     'lat' => -20.3082, 'lng' => -40.3154],
    ['nome' => 'Cruzamento',              'regiao' => 'Jucutuquara',     'lat' => -20.3145, 'lng' => -40.3208],
    ['nome' => 'De Lourdes',              'regiao' => 'Jucutuquara',     'lat' => -20.3065, 'lng' => -40.3186],
    ['nome' => 'Forte São João',          'regiao' => 'Jucutuquara',     'lat' => -20.3198, 'lng' => -40.3270],
    ['nome' => 'Fradinhos',               'regiao' => 'Jucutuquara',     'lat' => -20.3112, 'lng' => -40.3256],
    ['nome' => 'Gurigica',                'regiao' => 'Jucutuquara',     'lat' => -20.3055, 'lng' => -40.3112],
    ['nome' => 'Horto',                   'regiao' => 'Jucutuquara',     'lat' => -20.3095, 'lng' => -40.3130],
    ['nome' => 'Ilha de Santa Maria',     'regiao' => 'Jucutuquara',     'lat' => -20.3182, 'lng' => -40.3158],
    ['nome' => 'Jesus de Nazareth',       'regiao' => 'Jucutuquara',     'lat' => -20.3198, 'lng' => -40.2952],
    ['nome' => 'Jucutuquara',             'regiao' => 'Jucutuquara',     'lat' => -20.3124, 'lng' => -40.3175],
    ['nome' => 'Monte Belo',              'regiao' => 'Jucutuquara',     'lat' => -20.3162, 'lng' => -40.3105],
    ['nome' => 'Nazareth',                'regiao' => 'Jucutuquara',     'lat' => -20.3118, 'lng' => -40.3150],
    ['nome' => 'Romão',                   'regiao' => 'Jucutuquara',     'lat' => -20.3155, 'lng' => -40.3252],

    // Região 4 — Maruípe
    ['nome' => 'Andorinhas',              'regiao' => 'Maruípe',         'lat' => -20.2898, 'lng' => -40.3148],
    ['nome' => 'Bonfim',                  'regiao' => 'Maruípe',         'lat' => -20.3038, 'lng' => -40.3228],
    ['nome' => 'Da Penha',                'regiao' => 'Maruípe',         'lat' => -20.3012, 'lng' => -40.3208],
    ['nome' => 'Itararé',                 'regiao' => 'Maruípe',         'lat' => -20.2975, 'lng' => -40.3132],
    ['nome' => 'Joana D\'Arc',            'regiao' => 'Maruípe',         'lat' => -20.2940, 'lng' => -40.3248],
    ['nome' => 'Maruípe',                 'regiao' => 'Maruípe',         'lat' => -20.3025, 'lng' => -40.3185],
    ['nome' => 'Santa Cecília',           'regiao' => 'Maruípe',         'lat' => -20.3085, 'lng' => -40.3210],
    ['nome' => 'Santa Martha',            'regiao' => 'Maruípe',         'lat' => -20.2925, 'lng' => -40.3198],
    ['nome' => 'Santos Dumont',           'regiao' => 'Maruípe',         'lat' => -20.3010, 'lng' => -40.3268],
    ['nome' => 'São Benedito',            'regiao' => 'Maruípe',         'lat' => -20.3036, 'lng' => -40.3145],
    ['nome' => 'São Cristóvão',           'regiao' => 'Maruípe',         'lat' => -20.2975, 'lng' => -40.3252],
    ['nome' => 'Tabuazeiro',              'regiao' => 'Maruípe',         'lat' => -20.2962, 'lng' => -40.3185],

    // Região 5 — Praia do Canto
    ['nome' => 'Barro Vermelho',          'regiao' => 'Praia do Canto',  'lat' => -20.2965, 'lng' => -40.2978],
    ['nome' => 'Enseada do Suá',          'regiao' => 'Praia do Canto',  'lat' => -20.3138, 'lng' => -40.2895],
    ['nome' => 'Ilha do Boi',             'regiao' => 'Praia do Canto',  'lat' => -20.3095, 'lng' => -40.2815],
    ['nome' => 'Ilha do Frade',           'regiao' => 'Praia do Canto',  'lat' => -20.3038, 'lng' => -40.2812],
    ['nome' => 'Praia do Canto',          'regiao' => 'Praia do Canto',  'lat' => -20.2985, 'lng' => -40.2922],
    ['nome' => 'Praia do Suá',            'regiao' => 'Praia do Canto',  'lat' => -20.3112, 'lng' => -40.2968],
    ['nome' => 'Santa Helena',            'regiao' => 'Praia do Canto',  'lat' => -20.3065, 'lng' => -40.2952],
    ['nome' => 'Santa Lúcia',             'regiao' => 'Praia do Canto',  'lat' => -20.3022, 'lng' => -40.3005],
    ['nome' => 'Santa Luíza',             'regiao' => 'Praia do Canto',  'lat' => -20.2952, 'lng' => -40.3035],

    // Região 6 — Continental (Goiabeiras)
    ['nome' => 'Aeroporto',               'regiao' => 'Continental',     'lat' => -20.2582, 'lng' => -40.2865],
    ['nome' => 'Antônio Honório',         'regiao' => 'Continental',     'lat' => -20.2642, 'lng' => -40.2958],
    ['nome' => 'Goiabeiras',              'regiao' => 'Continental',     'lat' => -20.2658, 'lng' => -40.2995],
    ['nome' => 'Jabour',                  'regiao' => 'Continental',     'lat' => -20.2625, 'lng' => -40.2942],
    ['nome' => 'Maria Ortiz',             'regiao' => 'Continental',     'lat' => -20.2572, 'lng' => -40.3005],
    ['nome' => 'República',               'regiao' => 'Continental',     'lat' => -20.2735, 'lng' => -40.2958],
    ['nome' => 'Segurança do Lar',        'regiao' => 'Continental',     'lat' => -20.2672, 'lng' => -40.2932],
    ['nome' => 'Solon Borges',            'regiao' => 'Continental',     'lat' => -20.2622, 'lng' => -40.2975],

    // Região 7 — São Pedro
    ['nome' => 'Comdusa',                 'regiao' => 'São Pedro',       'lat' => -20.2835, 'lng' => -40.3368],
    ['nome' => 'Conquista',               'regiao' => 'São Pedro',       'lat' => -20.2865, 'lng' => -40.3408],
    ['nome' => 'Ilha das Caieiras',       'regiao' => 'São Pedro',       'lat' => -20.2825, 'lng' => -40.3422],
    ['nome' => 'Nova Palestina',          'regiao' => 'São Pedro',       'lat' => -20.2882, 'lng' => -40.3452],
    ['nome' => 'Redenção',                'regiao' => 'São Pedro',       'lat' => -20.2855, 'lng' => -40.3468],
    ['nome' => 'Resistência',             'regiao' => 'São Pedro',       'lat' => -20.2898, 'lng' => -40.3428],
    ['nome' => 'Santo André',             'regiao' => 'São Pedro',       'lat' => -20.2895, 'lng' => -40.3392],
    ['nome' => 'Santos Reis',             'regiao' => 'São Pedro',       'lat' => -20.2845, 'lng' => -40.3385],
    ['nome' => 'São José',                'regiao' => 'São Pedro',       'lat' => -20.2852, 'lng' => -40.3338],
    ['nome' => 'São Pedro',               'regiao' => 'São Pedro',       'lat' => -20.2868, 'lng' => -40.3365],

    // Região 8 — Jardim Camburi
    ['nome' => 'Jardim Camburi',          'regiao' => 'Jardim Camburi',  'lat' => -20.2588, 'lng' => -40.2685],
    ['nome' => 'Parque Industrial',       'regiao' => 'Jardim Camburi',  'lat' => -20.2448, 'lng' => -40.2640],

    // Região 9 — Jardim da Penha
    ['nome' => 'Boa Vista',               'regiao' => 'Jardim da Penha', 'lat' => -20.2652, 'lng' => -40.2912],
    ['nome' => 'Jardim da Penha',         'regiao' => 'Jardim da Penha', 'lat' => -20.2788, 'lng' => -40.2945],
    ['nome' => 'Mata da Praia',           'regiao' => 'Jardim da Penha', 'lat' => -20.2742, 'lng' => -40.2875],
    ['nome' => 'Morada de Camburi',       'regiao' => 'Jardim da Penha', 'lat' => -20.2708, 'lng' => -40.2925],
    ['nome' => 'Pontal de Camburi',       'regiao' => 'Jardim da Penha', 'lat' => -20.2875, 'lng' => -40.2972],
];
