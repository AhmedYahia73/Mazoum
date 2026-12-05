<?php

use App\Models\EventUserActions;
use App\Models\EventUsers;
use App\Models\Setting;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Http;


if (! function_exists('SendCarMsgTemplate')) {

    function SendCarMsgTemplate($to, $template_name, $language, $image_url, $param1, $param2, $param3, $phone_numer_id, $token, $url_button = null)
    {
        // تحويل القيم إلى نصوص وتنظيفها من السطور الجديدة أو المسافات المتعددة وضمان عدم إرسال نصوص فارغة لميتا
        $cleanParam = function ($val) {
            if (empty($val)) {
                return '-';
            }
            $str = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string) $val;
            $str = preg_replace('/[\r\n\t]+/', ' ', $str);
            $str = trim(preg_replace('/\s{2,}/u', ' ', $str));
            return $str !== '' ? $str : '-';
        };

        $p1 = $cleanParam($param1);
        $p2 = $cleanParam($param2);
        $p3 = $cleanParam($param3);

        // التأكد من وجود رابط صورة صالح للرأس وتحسين أبعاده وضغطه لمتطلبات ميتا لتجنب تشوه الصورة وظهور خلفية شفافة
        $headerImageUrl = !empty($image_url) ? $image_url : asset('11.png');
        $headerImageUrl = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($headerImageUrl);

        $components = [
            [
                'type' => 'header',
                'parameters' => [
                    [
                        'type' => 'image',
                        'image' => [
                            'link' => $headerImageUrl,
                        ],
                    ]
                ],
            ],
            [
                'type' => 'body',
                'parameters' => [
                    [
                        'type' => 'text',
                        'text' => $p1
                    ],
                    [
                        'type' => 'text',
                        'text' => $p2
                    ],
                    [
                        'type' => 'text',
                        'text' => $p3
                    ]
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [
                    [
                        'type' => 'text',
                        'text' => !empty($url_button) ? (string)$url_button : '?q='
                    ]
                ],
            ]
        ];

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => $components
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new \GuzzleHttp\Client();

        $response = $client->post($fullUrl, [
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Content-Type'   => 'application/json',
            ],
            'json' => $arr,
        ]);

        if ($response->getStatusCode() != 200) {
            \Illuminate\Support\Facades\Log::error('SendCarMsgTemplate Error: ' . $response->getBody()->getContents());
        }

        return $response;
    }
}

if (! function_exists('SendCarMsgTemplateV5')) {

    function SendCarMsgTemplateV5($to, $template_name, $language, $param1, $phone_numer_id, $token)
    {
        // تجهيز المتغيرات بناءً على القالب الذي يحتوي على متغير واحد {{1}}
        $parameters = [];

        if ($param1 !== null && $param1 !== '') {
            $parameters[] = [
                'type' => 'text',
                'text' => (string) $param1
            ];
        }

        $arr = [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $to,
            'type'              => 'template',
            'template'          => [
                'name'     => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [ 
                    [
                        'type'       => 'body',
                        'parameters' => $parameters
                    ],
                ]
            ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/' . $phone_numer_id . '/messages';

        $client = new \GuzzleHttp\Client();

        $response = $client->post($fullUrl, [
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'json' => $arr,
        ]);

        return $response;
    }
}



if (! function_exists('SendCustomMessageTemplate')) {

    function SendCustomMessageTemplate($to,$template_name,$language,$param1,$param2,$number,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $param1
                            ],
                            [
                                'type' => 'text',
                                'text' => $param2
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'not-attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'event_details'
                            ]
                        ],
                    ]
                  	/*
                    [
                        'type' => 'button',
                        'sub_type' => 'phone_number',
                        'index' => '0',

                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $number
                            ]
                        ],

                    ]
            		*/
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendWeddingDataV1ArImageTemplate')) {

    function SendWeddingDataV1ArImageTemplate($to,$template_name,$language,$param_1,$param_2,$param_3,$param_4,$param_5,$param_6, $param_7,$image_url,$phone_numer_id,$token, $header_type = "image")
    {
        if ($header_type === 'image' && !empty($image_url) && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $image_url = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($image_url);
        }

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'header',
                        'parameters' => [
                            [
                                'type' => $header_type,
                                $header_type => [
                                    'link' => $image_url,
                                ],
                            ]
                        ],
                    ],
                    [
                        'type' => 'body',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $param_1
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_2
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_3
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_4
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_5
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_6
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_7
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => 'attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'not-attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'location'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}

if (! function_exists('SendWeddingDataV1ArTemplate')) {

    function SendWeddingDataV1ArTemplate($to,$template_name,$language,$param_1,$param_2,$param_3,$param_4,$param_5,$param_6, $param_7,$image_url,$phone_numer_id,$token, $header_type = "image", $status = false)
    {
        if (func_num_args() >= 12 && function_exists('SendWeddingDataV1ArImageTemplate') && !$status) {
            return SendWeddingDataV1ArImageTemplate(...func_get_args());
        }

        if ($header_type === 'image' && !empty($image_url) && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $image_url = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($image_url);
        }

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'header',
                        'parameters' => [
                            [
                                'type' => $header_type,
                                $header_type => [
                                    'link' => $image_url,
                                ],
                            ]
                        ],
                    ],
                    [
                        'type' => 'body',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $param_1
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_2
                            ], 
                            [
                                'type' => 'text',
                                'text' => $param_3
                            ], 
                            [
                                'type' => 'text',
                                'text' => $param_4
                            ], 
                            [
                                'type' => 'text',
                                'text' => $param_5
                            ], 
                            [
                                'type' => 'text',
                                'text' => $param_6
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_7
                            ], 
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'not-attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'event_details'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}

if (! function_exists('SendEventDetailsArTemplate')) {

    function SendEventDetailsArTemplate($template_name,$language,$param_1,$param_2,$param_3,$param_4, $mapUrl, $phone_numer_id, $access_token, $customerPhone)
    {
        // استخراج الإحداثيات فقط لتجنب تكرار الرابط مع Base URL المعرف في قالب واتساب (https://www.google.com/maps/place/)
        if (!empty($mapUrl) && is_string($mapUrl)) {
            $decoded = urldecode($mapUrl);
            if (preg_match('/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/', $decoded, $matches)) {
                $mapUrl = $matches[1] . ',' . $matches[2];
            } elseif (preg_match('/[?&]q=([^&]+)/', $decoded, $matches)) {
                $mapUrl = $matches[1];
            } elseif (preg_match('/maps\/place\/([^\/\?]+)/', $decoded, $matches)) {
                $mapUrl = $matches[1];
            }
        }
        
        $response = Http::withToken($access_token)
        ->post('https://graph.facebook.com/v19.0/' . $phone_numer_id . '/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $customerPhone,
            'type'              => 'template',
            'template'          => [
                'name'     => $template_name,
                'language' => [
                    'code' => $language
                ], 
                'components' => [ 
                    [
                        'type'       => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $param_1],  // {{1}} اسم المدعو
                            ['type' => 'text', 'text' => $param_2],    // {{2}} التاريخ
                            ['type' => 'text', 'text' => $param_3],    // {{3}} اليوم
                            ['type' => 'text', 'text' => $param_4],    // {{4}} الوقت
                        ],
                    ],
                    [
                        'type'       => 'button',
                        'sub_type'   => 'url',
                        'index'      => '0',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $mapUrl // الجزء المتغير المكمل للرابط
                            ]
                        ],
                    ], 
                ],
            ]
        ]);
        return $response;
    }
}

if (! function_exists('SendScanMsgArTemplate')) {

    function SendScanMsgArTemplate($template_name, $language, $param_1, $param_2, $phone_numer_id, $access_token, $customerPhone)
    {
        $parameters = [
            ['type' => 'text', 'text' => (string) ($param_1 ?? '')],
        ];

        if ($param_2 !== null && $param_2 !== '') {
            $parameters[] = ['type' => 'text', 'text' => (string) $param_2];
        }

        $response = Http::withToken($access_token)
        ->post('https://graph.facebook.com/v19.0/' . $phone_numer_id . '/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $customerPhone,
            'type'              => 'template',
            'template'          => [
                'name'     => $template_name,
                'language' => [
                    'code' => $language
                ], 
                'components' => [ 
                    [
                        'type'       => 'body',
                        'parameters' => $parameters,
                    ], 
                ],
            ]
        ]);

        \Illuminate\Support\Facades\Log::info('SendScanMsgArTemplate response: ', [
            'to'       => $customerPhone,
            'template' => $template_name,
            'status'   => $response->status(),
            'body'     => $response->json(),
        ]);

        return $response;
    }
}


if (! function_exists('SendWeddingUtilityV1ArTemplate')) {

    function SendWeddingUtilityV1ArTemplate($to,$template_name,$language,$param_1,$param_2,$image_url,$phone_numer_id,$token, $header_type = "image")
    {
        if ($header_type === 'image' && !empty($image_url) && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $image_url = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($image_url);
        }

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'header',
                        'parameters' => [
                            [
                                'type' => $header_type,
                                $header_type => [
                                    'link' => $image_url,
                                ],
                            ]
                        ],
                    ],
                    [
                        'type' => 'body',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $param_1
                            ],
                            [
                                'type' => 'text',
                                'text' => $param_2
                            ],
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => 'attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'not-attend'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'location'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendWeddingDataV2ArTemplate')) {

    function SendWeddingDataV2ArTemplate($to,$template_name,$language,$user_name,$image_url,$phone_numer_id,$token)
    {
        if (!empty($image_url) && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $image_url = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($image_url);
        }

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'header',
                        'parameters' => [
                            [
                                'type' => 'image',
                                'image' => [
                                    'link' => $image_url,
                                ],
                            ]
                        ],
                    ],
                    [
                        'type' => 'body',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $user_name
                            ]
                        ]
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'key_id' => 123,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendWeddingDataAr10Template')) {

    function SendWeddingDataAr10Template($to,$template_name,$language,$image_url,$phone_numer_id,$token)
    {
        if (!empty($image_url) && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $image_url = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($image_url);
        }

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'header',
                        'parameters' => [
                            [
                                'type' => 'image',
                                'image' => [
                                    'link' => $image_url,
                                ],
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'key_id' => 123,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendWeddingDataV15Template')) {

    function SendWeddingDataV15Template($to,$template_name,$language,$location,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'url',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $location
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendMessageTemplate')) {

    function SendMessageTemplate($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendConfirmationTemplate')) {

    function SendConfirmationTemplate($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => 'yes'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'no'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendCongratulationArNewTemplate')) {

    function SendCongratulationArNewTemplate($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => 'yes-congrato'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'no-congrato'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendApologizedTemplate')) {

    function SendApologizedTemplate($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => 'yes-apologize'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => 'no-apologize'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}






if (! function_exists('SendWeddingDataV7ATemplate')) {

    function SendWeddingDataV7ATemplate($to,$template_name,$language,$user_name,$location,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $user_name
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'url',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $location
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendWeddingDataV9ArTemplate')) {

    function SendWeddingDataV9ArTemplate($to,$template_name,$language,$date,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            [
                                'type' => 'text',
                                'text' => $date
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}



if (! function_exists('SendCustomMessageV2ArTemplate')) {

    function SendCustomMessageV2ArTemplate($to, $template_name, $language, $param1, $param2, $image_url, $phone_numer_id, $token, $type = "image", $param3 = null, $param4 = null, $param5 = null)
    {
        // 1. تنظيف النصوص والتأكد من عدم إرسال نصوص فارغة لميتا
        $cleanParam = function ($val, $fallback = '-') {
            if ($val === null || $val === '') {
                return $fallback;
            }
            $str = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string) $val;
            $str = preg_replace('/[\r\n\t]+/', ' ', $str);
            $str = trim(preg_replace('/\s{2,}/u', ' ', $str));
            return $str !== '' ? $str : $fallback;
        };

        $p1 = $cleanParam($param1, 'ضيفنا العزيز');
        $p2 = $cleanParam($param2, '-');
        $p3 = $cleanParam($param3, '-');
        $p4 = $cleanParam($param4, '-');
        $p5 = $cleanParam($param5, '-');

        // 2. تجهيز رابط الميديا والتأكد من استبدال localhost وضبط الامتداد
        $headerFileUrl = !empty($image_url) ? $image_url : asset('11.png');
        $headerFileUrl = preg_replace('#^https?://(localhost|127\.0\.0\.1)(:\d+)?#i', 'https://mazoom.online', $headerFileUrl);

        $headerType = match (strtolower((string)$type)) {
            'video' => 'video',
            'pdf', 'document' => 'document',
            default => 'image',
        };

        if ($headerType === 'image' && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $headerFileUrl = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($headerFileUrl);
        }

        $headerParameter = [
            'type' => $headerType,
            $headerType => [
                'link' => $headerFileUrl,
            ],
        ];

        if ($headerType === 'document') {
            $parsedPath = parse_url($headerFileUrl, PHP_URL_PATH);
            $docName = $parsedPath ? basename($parsedPath) : 'document.pdf';
            $headerParameter[$headerType]['filename'] = $docName;
        }

        $fullUrl = 'https://graph.facebook.com/v18.0/' . $phone_numer_id . '/messages';
        $client = new \GuzzleHttp\Client();

        $sendPayload = function ($components) use ($client, $fullUrl, $to, $template_name, $language, $token) {
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $to,
                'type'              => 'template',
                'template'          => [
                    'name'       => $template_name,
                    'language'   => ['code' => $language],
                    'components' => $components,
                ],
            ];

            return $client->post($fullUrl, [
                'http_errors' => false,
                'headers'     => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ],
                'json'        => $payload,
            ]);
        };

        // المحاولة 1: التنسيق المعتمد في ميتا (هيدر ميديا + 5 متغيرات body + زرين تفاعليين reply__message و price_quote)
        $attempt1 = [
            [
                'type' => 'header',
                'parameters' => [$headerParameter],
            ],
            [
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $p1],
                    ['type' => 'text', 'text' => $p2],
                    ['type' => 'text', 'text' => $p3],
                    ['type' => 'text', 'text' => $p4],
                    ['type' => 'text', 'text' => $p5],
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '0',
                'parameters' => [
                    ['type' => 'payload', 'payload' => 'reply__message']
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '1',
                'parameters' => [
                    ['type' => 'payload', 'payload' => 'price_quote']
                ],
            ],
        ];

        $response = $sendPayload($attempt1);
        if ($response && $response->getStatusCode() === 200) {
            return $response;
        }

        $bodyRaw = $response ? (string) $response->getBody() : '';
        $bodyData = json_decode($bodyRaw, true);
        $errorCode = $bodyData['error']['code'] ?? null;

        // إذا كان الخطأ 132000 (عدم تطابق عدد المتغيرات)، نجرب البدائل تباعاً
        if ($errorCode == 132000) {
            \Illuminate\Support\Facades\Log::warning("SendCustomMessageV2ArTemplate #132000 for {$template_name}, trying fallbacks. Meta error: " . $bodyRaw);

            // البديل 1: هيدر ميديا + متغيرين body + زرين تفاعليين
            $fallback1 = [
                [
                    'type' => 'header',
                    'parameters' => [$headerParameter],
                ],
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $p1],
                        ['type' => 'text', 'text' => $p2],
                    ],
                ],
                [
                    'type' => 'button',
                    'sub_type' => 'quick_reply',
                    'index' => '0',
                    'parameters' => [
                        ['type' => 'payload', 'payload' => 'reply__message']
                    ],
                ],
                [
                    'type' => 'button',
                    'sub_type' => 'quick_reply',
                    'index' => '1',
                    'parameters' => [
                        ['type' => 'payload', 'payload' => 'price_quote']
                    ],
                ],
            ];
            $res = $sendPayload($fallback1);
            if ($res && $res->getStatusCode() === 200) {
                return $res;
            }

            // البديل 2: هيدر ميديا + متغيرين body بدون أزرار
            $fallback2 = [
                [
                    'type' => 'header',
                    'parameters' => [$headerParameter],
                ],
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $p1],
                        ['type' => 'text', 'text' => $p2],
                    ],
                ],
            ];
            $res = $sendPayload($fallback2);
            if ($res && $res->getStatusCode() === 200) {
                return $res;
            }

            // البديل 3: بدون هيدر + متغيرين + 3 أزرار سريعة (attend, not-attend, event_details)
            $fallback3 = [
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $p1],
                        ['type' => 'text', 'text' => $p2],
                    ],
                ],
                [
                    'type' => 'button',
                    'sub_type' => 'quick_reply',
                    'index' => '0',
                    'parameters' => [
                        ['type' => 'payload', 'payload' => 'attend']
                    ],
                ],
                [
                    'type' => 'button',
                    'sub_type' => 'quick_reply',
                    'index' => '1',
                    'parameters' => [
                        ['type' => 'payload', 'payload' => 'not-attend']
                    ],
                ],
                [
                    'type' => 'button',
                    'sub_type' => 'quick_reply',
                    'index' => '2',
                    'parameters' => [
                        ['type' => 'payload', 'payload' => 'event_details']
                    ],
                ],
            ];
            $res = $sendPayload($fallback3);
            if ($res && $res->getStatusCode() === 200) {
                return $res;
            }

            // البديل 4: بدون هيدر + متغير واحد ($message)
            $fallback4 = [
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $p2],
                    ],
                ],
            ];
            $res = $sendPayload($fallback4);
            if ($res && $res->getStatusCode() === 200) {
                return $res;
            }

            // البديل 5: هيدر ميديا + متغير واحد ($message)
            $fallback5 = [
                [
                    'type' => 'header',
                    'parameters' => [$headerParameter],
                ],
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $p2],
                    ],
                ],
            ];
            $res = $sendPayload($fallback5);
            if ($res && $res->getStatusCode() === 200) {
                return $res;
            }
        }

        if ($response && $response->getStatusCode() !== 200) {
            \Illuminate\Support\Facades\Log::error("SendCustomMessageV2ArTemplate final error for {$template_name}: " . $bodyRaw);
        }

        return $response;
    }
}

if (! function_exists('SendCustomMessageV3ArTemplate')) {

    /**
     * إرسال رسالة مخصصة (هيدر ميديا + متغيرين في النص + زرين تفاعليين reply__message و price_quote)
     */
    function SendCustomMessageV3ArTemplate($to, $template_name, $language, $param1, $param2, $image_url, $phone_numer_id, $token, $type = "image")
    {
        $cleanParam = function ($val, $fallback = '-') {
            if ($val === null || $val === '') {
                return $fallback;
            }
            $str = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string) $val;
            $str = preg_replace('/[\r\n\t]+/', ' ', $str);
            $str = trim(preg_replace('/\s{2,}/u', ' ', $str));
            return $str !== '' ? $str : $fallback;
        };

        $p1 = $cleanParam($param1, 'ضيفنا العزيز');
        $p2 = $cleanParam($param2, '-');

        $headerFileUrl = !empty($image_url) ? $image_url : asset('11.png');
        $headerFileUrl = preg_replace('#^https?://(localhost|127\.0\.0\.1)(:\d+)?#i', 'https://mazoom.online', $headerFileUrl);

        $headerType = match (strtolower((string) $type)) {
            'video' => 'video',
            'pdf', 'document' => 'document',
            default => 'image',
        };

        if ($headerType === 'image' && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $headerFileUrl = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($headerFileUrl);
        }

        $headerParameter = [
            'type' => $headerType,
            $headerType => [
                'link' => $headerFileUrl,
            ],
        ];

        if ($headerType === 'document') {
            $parsedPath = parse_url($headerFileUrl, PHP_URL_PATH);
            $docName = $parsedPath ? basename($parsedPath) : 'document.pdf';
            $headerParameter[$headerType]['filename'] = $docName;
        }

        $fullUrl = 'https://graph.facebook.com/v18.0/' . $phone_numer_id . '/messages';
        $client = new \GuzzleHttp\Client();

        $sendPayload = function ($components) use ($client, $fullUrl, $to, $template_name, $language, $token) {
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $to,
                'type'              => 'template',
                'template'          => [
                    'name'       => $template_name,
                    'language'   => ['code' => $language],
                    'components' => $components,
                ],
            ];

            return $client->post($fullUrl, [
                'http_errors' => false,
                'headers'     => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ],
                'json'        => $payload,
            ]);
        };

        $components = [
            [
                'type' => 'header',
                'parameters' => [$headerParameter],
            ],
            [
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $p1],
                    ['type' => 'text', 'text' => $p2],
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '0',
                'parameters' => [
                    ['type' => 'payload', 'payload' => 'reply__message']
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '1',
                'parameters' => [
                    ['type' => 'payload', 'payload' => 'price_quote']
                ],
            ],
        ];

        $response = $sendPayload($components);
        if ($response && $response->getStatusCode() === 200) {
            return $response;
        }

        $bodyRaw = $response ? (string) $response->getBody() : '';
        \Illuminate\Support\Facades\Log::error("SendCustomMessageV3ArTemplate error for {$template_name}: " . $bodyRaw);

        return $response;
    }
}



if (! function_exists('SendArFlowV1Template')) {

    function SendArFlowV1Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV2Template')) {

    function SendArFlowV2Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV3Template')) {

    function SendArFlowV3Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV4Template')) {

    function SendArFlowV4Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '3',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '4'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV5Template')) {

    function SendArFlowV5Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '3',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '4'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '4',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '5'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV6Template')) {

    function SendArFlowV6Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '3',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '4'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '4',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '5'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '5',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '6'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV7Template')) {

    function SendArFlowV7Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '3',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '4'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '4',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '5'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '5',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '6'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '6',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '7'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV8Template')) {

    function SendArFlowV8Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '3',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '4'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '4',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '5'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '5',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '6'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '6',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '7'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '7',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '8'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}


if (! function_exists('SendArFlowV9Template')) {

    function SendArFlowV9Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '3',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '4'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '4',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '5'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '5',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '6'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '6',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '7'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '7',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '8'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '8',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '9'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}

if (! function_exists('SendArFlowV10Template')) {

    function SendArFlowV10Template($to,$template_name,$language,$phone_numer_id,$token)
    {

        $arr = [
          'messaging_product' => 'whatsapp',
          'recipient_type' => 'individual',
          'to' => $to,
          'type' => 'template',
          'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => [
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '0',
                        'parameters' => [
                            [
                                'type' => 'PAYLOAD',
                                'payload' => '1'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '1',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '2'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '2',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '3'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '3',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '4'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '4',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '5'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '5',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '6'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '6',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '7'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '7',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '8'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '8',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '9'
                            ]
                        ],
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'quick_reply',
                        'index' => '9',
                        'parameters' => [
                            [
                                'type' => 'payload',
                                'payload' => '10'
                            ]
                        ],
                    ]
                ]
           ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new Client();

        $response = $client->post($fullUrl, [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
            ],
            'json' => $arr,
        ]);

        return $response;

    }
}

if (! function_exists('SendCustomMediaMsgTemplate')) {

    function SendCustomMediaMsgTemplate($to, $template_name, $language, $file_url, $type, $param1, $param2, $param3, $param4, $param5, $phone_numer_id, $token)
    {
        // تحويل القيم إلى نصوص وتنظيفها من السطور الجديدة أو المسافات المتعددة وضمان عدم إرسال نصوص فارغة لميتا
        $cleanParam = function ($val) {
            if (empty($val)) {
                return '-';
            }
            $str = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string) $val;
            $str = preg_replace('/[\r\n\t]+/', ' ', $str);
            $str = trim(preg_replace('/\s{2,}/u', ' ', $str));
            return $str !== '' ? $str : '-';
        };

        $p1 = $cleanParam($param1);
        $p2 = $cleanParam($param2);
        $p3 = $cleanParam($param3);
        $p4 = $cleanParam($param4);
        $p5 = $cleanParam($param5);

        // التأكد من وجود رابط ملف صالح للرأس وإصلاح مشكلة http://localhost عند التشغيل من الـ Cron Job / CLI
        $headerFileUrl = !empty($file_url) ? $file_url : asset('11.png');
        $headerFileUrl = preg_replace('#^https?://(localhost|127\.0\.0\.1)(:\d+)?#i', 'https://mazoom.online', $headerFileUrl);

        // تحديد نوع الهيدر المناسب لميتا (image, video, document)
        $headerType = match (strtolower((string)$type)) {
            'video' => 'video',
            'pdf', 'document' => 'document',
            default => 'image',
        };

        if ($headerType === 'image' && !empty($headerFileUrl) && class_exists('\App\Services\WhatsApp\WhatsAppMediaOptimizerService')) {
            $headerFileUrl = \App\Services\WhatsApp\WhatsAppMediaOptimizerService::optimizeHeaderImageUrl($headerFileUrl);
        }

        $headerParameter = [
            'type' => $headerType,
            $headerType => [
                'link' => $headerFileUrl,
            ],
        ];

        // في حال كان المستند PDF يمكن تمرير اسم الملف بصورة اختيارية
        if ($headerType === 'document') {
            $parsedPath = parse_url($headerFileUrl, PHP_URL_PATH);
            $docName = $parsedPath ? basename($parsedPath) : 'document.pdf';
            $headerParameter[$headerType]['filename'] = $docName;
        }

        $components = [
            [
                'type' => 'header',
                'parameters' => [
                    $headerParameter
                ],
            ],
            [
                'type' => 'body',
                'parameters' => [
                    [
                        'type' => 'text',
                        'text' => $p1
                    ],
                    [
                        'type' => 'text',
                        'text' => $p2
                    ],
                    [
                        'type' => 'text',
                        'text' => $p3
                    ],
                    [
                        'type' => 'text',
                        'text' => $p4
                    ],
                    [
                        'type' => 'text',
                        'text' => $p5
                    ]
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '0',
                'parameters' => [
                    [
                        'type' => 'payload',
                        'payload' => 'reply__message'
                    ]
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '1',
                'parameters' => [
                    [
                        'type' => 'payload',
                        'payload' => 'price_quote'
                    ]
                ],
            ]
        ];

        $arr = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ],
                'components' => $components
            ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new \GuzzleHttp\Client();

        $response = $client->post($fullUrl, [
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Content-Type'   => 'application/json',
            ],
            'json' => $arr,
        ]);

        if ($response->getStatusCode() != 200) {
            \Illuminate\Support\Facades\Log::error('SendCustomMediaMsgTemplate Error: ' . $response->getBody()->getContents());
        }

        return $response;
    }
}

if (! function_exists('SendSimpleTemplateMsg')) {

    function SendSimpleTemplateMsg($to, $template_name, $language, $phone_numer_id, $token)
    {
        $arr = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $template_name,
                'language' => [
                    'code' => $language
                ]
            ],
        ];

        $fullUrl = 'https://graph.facebook.com/v18.0/'.$phone_numer_id.'/messages';

        $client = new \GuzzleHttp\Client();

        $response = $client->post($fullUrl, [
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Content-Type'   => 'application/json',
            ],
            'json' => $arr,
        ]);

        if ($response->getStatusCode() != 200) {
            \Illuminate\Support\Facades\Log::error("SendSimpleTemplateMsg ({$template_name}) Error: " . $response->getBody()->getContents());
        }

        return $response;
    }
}



if (! function_exists('SendInteractiveButtonsMsg')) {

    /**
     * إرسال رسالة تفاعلية تحتوي على أزرار بدون الحاجة لقالب معتمد في ميتا
     */
    function SendInteractiveButtonsMsg($to, $body_text, array $buttons, $phone_numer_id = null, $token = null, $header_text = null, $footer_text = null)
    {
        return \App\Services\WhatsApp\WhatsAppInteractiveService::sendInteractiveButtons(
            $to,
            $body_text,
            $buttons,
            $phone_numer_id,
            $token,
            $header_text,
            $footer_text
        );
    }
}

if (! function_exists('SendCustomTestInteractiveMsg')) {

    /**
     * إرسال رسالة الاختبار:
     * النص: مرحبا بك استاذ سعيد فى التمبلت الجديد
     * الأزرار: [ تم بنجاح , الله ينورر ]
     */
    function SendCustomTestInteractiveMsg($to, $phone_numer_id = null, $token = null, $name = 'استاذ سعيد')
    {
        return \App\Services\WhatsApp\WhatsAppInteractiveService::sendTestInteractiveMessage(
            $to,
            $phone_numer_id,
            $token,
            $name
        );
    }
}

if (! function_exists('SendFreeInvitationMsg')) {
    /**
     * إرسال كارت الدعوة التفاعلي المجاني بدون تمبلت معتمد
     */
    function SendFreeInvitationMsg($to, array $params, $phone_numer_id = null, $token = null, $customBody = null)
    {
        return \App\Services\WhatsApp\WhatsAppFreeMessageService::sendInvitationMessage(
            $to,
            $params,
            $phone_numer_id,
            $token,
            $customBody
        );
    }
}

if (! function_exists('SendFreeEventDetailsMsg')) {
    /**
     * إرسال تفاصيل المناسبة المجانية مع رابط خريطة جوجل
     */
    function SendFreeEventDetailsMsg($to, $event, $phone_numer_id = null, $token = null)
    {
        return \App\Services\WhatsApp\WhatsAppFreeMessageService::sendEventDetailsMessage(
            $to,
            $event,
            $phone_numer_id,
            $token
        );
    }
}

if (! function_exists('SendFreeQrCodeMsg')) {
    /**
     * إرسال صورة الـ QR Code مع نص توضيحي مجاني
     */
    function SendFreeQrCodeMsg($to, $qrImageUrl, $attendCount = 1, $userName = null, $phone_numer_id = null, $token = null, $customCaption = null)
    {
        return \App\Services\WhatsApp\WhatsAppFreeMessageService::sendQrCodeMessage(
            $to,
            $qrImageUrl,
            $attendCount,
            $userName,
            $phone_numer_id,
            $token,
            $customCaption
        );
    }
}

if (! function_exists('SendFreeCongratulationPromptMsg')) {
    /**
     * إرسال سؤال التهنئة التفاعلي المجاني بأزرار نعم / لا
     */
    function SendFreeCongratulationPromptMsg($to, $phone_numer_id = null, $token = null)
    {
        return \App\Services\WhatsApp\WhatsAppFreeMessageService::sendCongratulationPromptMessage(
            $to,
            $phone_numer_id,
            $token
        );
    }
}

if (! function_exists('SendFreeApologyPromptMsg')) {
    /**
     * إرسال سؤال الاعتذار التفاعلي المجاني بأزرار نعم / لا
     */
    function SendFreeApologyPromptMsg($to, $phone_numer_id = null, $token = null)
    {
        return \App\Services\WhatsApp\WhatsAppFreeMessageService::sendApologyPromptMessage(
            $to,
            $phone_numer_id,
            $token
        );
    }
}

if (! function_exists('SendFreeAttendeesCountMsg')) {
    /**
     * إرسال خيارات تحديد عدد الحضور بأزرار أو قائمة مجانية بدون Flow Template
     */
    function SendFreeAttendeesCountMsg($to, $available, $phone_numer_id = null, $token = null)
    {
        return \App\Services\WhatsApp\WhatsAppFreeMessageService::sendAttendeesCountSelectionMessage(
            $to,
            (int)$available,
            $phone_numer_id,
            $token
        );
    }
}

if (! function_exists('SendFreeTextMsg')) {
    /**
     * إرسال رسالة نصية مجانية بدون تمبلت
     */
    function SendFreeTextMsg($to, $text, $phone_numer_id = null, $token = null, $previewUrl = true)
    {
        return \App\Services\WhatsApp\WhatsAppFreeMessageService::sendText(
            $to,
            $text,
            $phone_numer_id,
            $token,
            $previewUrl
        );
    }
}

if (! function_exists('SendLinkInvitationTemplate')) {
    /**
     * إرسال قوالب دعوات الرابط المعتمدة في Meta:
     * - صورة: invitation_link
     * - فيديو: video_link_invitation
     * - ملف PDF: link_invitation_pdf
     *
     * الأزرار:
     * 1. زيارة موقع الويب (ديناميكي) -> كود المدعو
     * 2. زيارة موقع الويب (ديناميكي) -> كود المدعو
     * 3. رد سريع -> event_details
     */
    function SendLinkInvitationTemplate(
        $to,
        $type,
        $media_url,
        $param_1,
        $param_2,
        $param_3,
        $param_4,
        $param_5,
        $param_6,
        $param_7,
        $code,
        $phone_numer_id = null,
        $token = null,
        $language = 'ar'
    ) {
        $bodyParams = [$param_1, $param_2, $param_3, $param_4, $param_5, $param_6, $param_7];

        return \App\Services\WhatsApp\WhatsAppLinkInvitationService::sendMessage(
            $to,
            $type,
            $media_url,
            $bodyParams,
            $code,
            $phone_numer_id,
            $token,
            $language
        );
    }
}

