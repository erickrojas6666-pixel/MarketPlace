<?php

/**
 * Reglas de negocio de OficiosYa (configurables sin tocar código).
 * Los módulos aún no construidos se activan con su variable en .env.
 */
return [

    // RF-26: horas que el cliente tiene para confirmar un trabajo completado.
    // Pasado el plazo, el scheduler lo confirma solo (48 a 72 h según el documento).
    'horas_confirmacion_automatica' => (int) env('MARKETPLACE_HORAS_CONFIRMACION', 72),

    // Comisión de la plataforma sobre cada trabajo concretado (10 % a 15 % según el documento).
    'comision_porcentaje' => (float) env('MARKETPLACE_COMISION', 12),

    // Correo transaccional: 'resend' (API REST) o 'smtp' (usa MAIL_* de Laravel; MAIL_MAILER=log para probar).
    'correo' => env('MARKETPLACE_CORREO', 'resend'),

    // Pasarela de pago: 'simulada' (por defecto; retiene el pago al instante, sin dinero real)
    // o 'mercadopago' (Checkout Pro; requiere MP_ACCESS_TOKEN).
    'pasarela' => env('MARKETPLACE_PASARELA', 'simulada'),

    // Fotos (perfil, portafolio y evidencia de pedidos). Ver docs/FOTOS.md.
    // En local: 'public' y 'local'. En producción: 'r2_publico' y 'r2_privado' (Cloudflare R2).
    'fotos' => [
        'disco_publico'            => env('FOTOS_DISCO_PUBLICO', 'public'),
        'disco_privado'            => env('FOTOS_DISCO_PRIVADO', 'local'),
        'max_kb'                   => (int) env('FOTOS_MAX_KB', 6144),
        'lado_max'                 => 1600,   // px, imagen principal
        'lado_miniatura'           => 400,    // px, miniatura
        'max_por_servicio'         => 8,      // fotos de portafolio por servicio
        'max_evidencias_por_parte' => 12,     // fotos de evidencia por pedido y por persona
        'minutos_url_privada'      => 5,
    ],

    // Verificación de identidad (RF-05 a RF-08). Los documentos van cifrados en el disco privado.
    'verificacion' => [
        'tipos_requeridos'       => ['ine_frente', 'ine_reverso', 'comprobante_domicilio'],
        'lado_max'               => 2000,   // px: la INE debe seguir legible
        'exigir_documentos'      => (bool) env('VERIFICACION_EXIGIR_DOCUMENTOS', true),
        'retencion_dias'         => (int) env('VERIFICACION_RETENCION_DIAS', 180),
        'minutos_acceso_revisor' => 15,
    ],

    // Chat del pedido (RF-22). Ver docs/CHAT.md.
    'chat' => [
        'max_caracteres' => (int) env('CHAT_MAX_CARACTERES', 1000),
        'retencion_dias' => (int) env('CHAT_RETENCION_DIAS', 180), // tras terminar el pedido
    ],

    // Moderación de solicitudes (ver docs/MODERACION.md). El texto que escribe el cliente (dirección y
    // comentarios) se compara con estas frases, sin importar mayúsculas, acentos ni signos.
    //  - 'bloqueo':  la solicitud se rechaza al instante y queda registrada para el equipo.
    //  - 'revision': la solicitud se crea pero queda retenida hasta que un administrador la apruebe.
    // Es una lista inicial: ajústala con lo que vean en el panel de moderación. Un filtro de palabras
    // nunca es perfecto (ni debe serlo: por eso lo dudoso va a revisión humana en lugar de bloquearse).
    'moderacion' => [
        'habilitada' => (bool) env('MODERACION_HABILITADA', true),

        'categorias' => [
            'drogas' => [
                'etiqueta' => 'Drogas o sustancias ilegales',
                'bloqueo'  => ['cocaina', 'heroina', 'fentanilo', 'metanfetamina', 'narcotico', 'narcomenudeo', 'droga', 'venta de marihuana'],
                'revision' => ['marihuana', 'cannabis'],
            ],
            'armas' => [
                'etiqueta' => 'Armas o explosivos',
                'bloqueo'  => ['arma de fuego', 'armas de fuego', 'venta de armas', 'municion', 'explosivo', 'cuerno de chivo', 'ak47', 'ak 47'],
                'revision' => ['rifle', 'escopeta', 'arma'],
            ],
            'documentos_falsos' => [
                'etiqueta' => 'Documentos falsos, fraude o lavado de dinero',
                'bloqueo'  => [
                    'documento falso', 'documentos falsos', 'identificacion falsa', 'identificaciones falsas', 'ine falsa',
                    'licencia falsa', 'pasaporte falso', 'titulo falso', 'factura falsa', 'facturas falsas',
                    'falsificar', 'falsificacion', 'clonar tarjeta', 'tarjetas clonadas', 'lavado de dinero',
                ],
                'revision' => [],
            ],
            'violencia' => [
                'etiqueta' => 'Violencia, extorsión o secuestro',
                'bloqueo'  => ['sicario', 'asesinar', 'secuestro', 'secuestrar', 'extorsion', 'extorsionar', 'cobro de piso', 'ajuste de cuentas', 'dar una golpiza', 'dar una paliza'],
                'revision' => ['amenazar', 'intimidar', 'venganza'],
            ],
            'explotacion' => [
                'etiqueta' => 'Contenido sexual o trata de personas',
                'bloqueo'  => ['prostitucion', 'trata de personas', 'servicios sexuales', 'pornografia', 'escort'],
                'revision' => ['sexo', 'final feliz'],
            ],
            'intrusion' => [
                'etiqueta' => 'Espionaje, hackeo o acceso a propiedad ajena',
                'bloqueo'  => [],
                'revision' => [
                    'espiar', 'hackear', 'hackeo', 'robar contrasenas', 'robar cuenta', 'rastrear celular',
                    'sin que se entere', 'sin que se de cuenta', 'sin que lo sepa', 'sin que ella sepa', 'sin que el sepa',
                    'propiedad ajena', 'casa ajena', 'auto ajeno', 'carro ajeno',
                ],
            ],
            'fuera_de_plataforma' => [
                'etiqueta' => 'Intento de tratar o pagar fuera de la plataforma',
                'bloqueo'  => [],
                'revision' => ['fuera de la plataforma', 'fuera de la app', 'por fuera de la app', 'pagar por fuera', 'pago por fuera', 'sin pasar por la app', 'sin pasar por la plataforma'],
            ],
        ],
    ],

    // Interruptores de módulos (ver TransicionesPedido::mapa()).
    'cotizaciones_habilitadas' => (bool) env('MARKETPLACE_COTIZACIONES', false),
    'escrow_habilitado'        => (bool) env('MARKETPLACE_ESCROW', false),
    'disputas_habilitadas'     => (bool) env('MARKETPLACE_DISPUTAS', false),

];
