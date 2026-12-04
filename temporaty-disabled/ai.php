<?php

if (!defined('ABSPATH')) {
    exit;
}

class DAAP_AI_CRUD_API
{
    private $namespace = 'daap/v1';
    private $settings_table_name;

    public function __construct()
    {
        global $wpdb;
        $this->settings_table_name = $wpdb->prefix . 'daap_settings';
    }

    // Register REST API routes
    public function register_routes()
    {
        register_rest_route($this->namespace, '/ai', array(
            array(
                'methods'  => 'POST',
                'callback' => array($this, 'ai_query'),
                'permission_callback' => array('DAAP_CRUD_Common_Callbacks', 'rest_api_permission_check'),

            ),
        ));
    }


    public function ai_query($request)
    {
        global $wpdb;

        $data = $request->get_json_params();

        $settings = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i LIMIT 1",
            $this->settings_table_name
        ));

        $textAISettings = json_decode($settings->textAISettings);

        if (!$textAISettings->enabled) {
            return new WP_Error('ia_not_enabled', 'Text AI is not enabled', array('status' => 404));
        }

        $aiProvider = getAIProvider($textAISettings);


        $aiResult = $aiProvider->query($data["query"], $data["template"]);

        if ($aiResult) {
            $finalRes = (object) array("output" =>  $aiResult->response);
            return new WP_REST_Response($finalRes, 200);
        } else {
            return new WP_Error('no_response', 'There is not response from AI assistant', array('status' => 404));
        }
    }
}

class DeepSeekAIProvider
{
    public $aiSettings;

    public function __construct($aiSettings)
    {
        $this->aiSettings = $aiSettings;
    }

    public function query($query, $templateProperty)
    {
        $prompt = createPrompt(
            $query,
            $this->aiSettings->$templateProperty,
        );

        $endpoint = "https://api.deepseek.com/chat/completions";

        $data = [
            'model' =>  'deepseek-chat',
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ]
        ];

        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->aiSettings->key,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data)
        ]);

        if (is_wp_error($response)) {
            return (object) array('error' => $response->get_error_message());
        } else {
            $resObj  = json_decode(wp_remote_retrieve_body($response), true);
            $responseContent = $resObj['choices'][0]['message']['content'];

            return (object)   array('response' => extractResultFromAIResponse($responseContent));
        }
    }
}



class OpenAIProvider
{
    public $aiSettings;

    public function __construct($aiSettings)
    {
        $this->aiSettings = $aiSettings;
    }

    public function query($query, $templateProperty)
    {
        $prompt = createPrompt(
            $query,
            $this->aiSettings->$templateProperty,
        );

        $endpoint = "https://api.openai.com/v1/responses";

        $data = [
            'model' =>  'gpt-4o',
            'input' => $prompt
        ];

        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->aiSettings->key,
                'Content-Type' => 'application/json'
            ],
            'body' => json_encode($data)
        ]);

        if (is_wp_error($response)) {
            return (object) array('error' => $response->get_error_message());
        } else {
            $resObj  = json_decode(wp_remote_retrieve_body($response), true);
            $responseContent = $resObj['output'][0]['content'][0]['text'];

            return (object)   array('response' => extractResultFromAIResponse($responseContent));
        }
    }
}

class ReplicateAIProvider
{
    public $aiSettings;

    public function __construct($aiSettings)
    {
        $this->aiSettings = $aiSettings;
    }

    public function query($query, $templateProperty)
    {

        $prompt = createPrompt(
            $query,
            $this->aiSettings->$templateProperty,
        );


        $url = "https://api.replicate.com/v1/models/" . $this->aiSettings->providerConfig->replicate->model . "/predictions";

        $data = (object) array("input" => (object) array("prompt" =>  $prompt));


        $headers = [
            'Prefer' => 'wait',
            'Authorization' => 'Bearer ' . $this->aiSettings->key,
            'Content-Type'  => 'application/json',
        ];

        $response = wp_remote_post($url, [
            'headers' => $headers,
            'body'    => json_encode($data),
        ]);

        // TODO: handle: [body] => {"title":"Unauthenticated","detail":"You did not pass a valid authentication token","status":401}

        $body = json_decode($response["body"]);

        if (is_array($body->output)) {
            $aiOutput = implode("", $body->output);
            $aiValue = extractResultFromAIResponse($aiOutput);
            return (object) array("response" => $aiValue);
        }

        return (object) array("response" => "");
    }
}


class NoImplementationAPProvider
{
    private $aiSettings;

    public function __construct($aiSettings)
    {
        $this->aiSettings = $aiSettings;
    }

    public function query()
    {
        return "";
    }
}

function getAIProvider($aiSettings)
{

    if ($aiSettings->provider === "replicate") {
        return new ReplicateAIProvider($aiSettings);
    } elseif ($aiSettings->provider === "openai") {
        return new OpenAIProvider($aiSettings);
    } elseif ($aiSettings->provider === "deepseek") {
        return new DeepSeekAIProvider($aiSettings);
    }

    return new NoImplementationAPProvider($aiSettings);
}

function createPrompt(
    $query,
    $template
) {
    $wrap = " Wrap the final output in three asterisks (***): ";
    $prompt = $template . $wrap . $query;

    return $prompt;
};

function extractResultFromAIResponse($aiOutput)
{
    $regex = '/\*\*\*[\s\S]*?\*\*\*/';
    preg_match_all($regex, $aiOutput, $matches);
    $extractedText = $matches[0] ? array_map(function ($match) {
        return str_replace('***', '', $match);
    }, $matches[0]) : [];

    // if not found try from ***...
    if (empty($extractedText[0])) {
        $idx = strpos($aiOutput, '***');
        if ($idx !== false) {
            $extractedText = [trim(substr($aiOutput, $idx + 3))];
        }

        $regex = '/\*\*\*(.*?)/';
        preg_match_all($regex, $aiOutput, $matches);
        $extractedText = $matches[0] ? array_map(function ($match) {
            return str_replace('***', '', $match);
        }, $matches[0]) : [];
    }

    return !empty($extractedText[0]) ? trim($extractedText[0]) : '';
}
