<?php

namespace Novapay\Api;

class ApiClient
{
    const HOST_LIVE = 'https://api-ecom.novapay.ua';
    const HOST_TEST = 'https://api-qecom.novapay.ua';
    const API_VERSION = 'v1';

    private $baseUri = '';
    private $publicKey = '';
    private $privateKey = '';
    private $logData = [];
    private $request = [];

    public function __construct(
        $publicKey = '',
        $privateKey = '',
        $isLive = false
    ) {
        $this->publicKey = $publicKey;
        $this->privateKey = $privateKey;
        $this->baseUri = $isLive ? self::HOST_LIVE : self::HOST_TEST;
        $this->baseUri .= '/' . self::API_VERSION;

        $this->request['POST/session'] = function($data) {
            return (new Request\Session($data))->jsonSerialize();
        };

        $this->request['POST/payment'] = function($data) {
            return (new Request\Payment($data))->jsonSerialize();
        };

        $this->request['POST/get-status'] = function($data) {
            return (new Request\GetStatus($data))->jsonSerialize();
        };

        $this->request['POST/void'] = function($data) {
            return (new Request\VoidSession($data))->jsonSerialize();
        };

        $this->request['POST/complete-hold'] = function($data) {
            return (new Request\CompleteHold($data))->jsonSerialize();
        };
        
    }

    public function send($method = 'POST', $path = '', $bodyParams = [])
    {
        $this->logData = [];
        $jsonBody = $this->request[$method . $path]($bodyParams);

        $this->logData['request'] = [
            'method' => $method,
            'path' => $path,
            'body' => $jsonBody,
        ];

        $signature = null;  
        $key = openssl_pkey_get_private($this->privateKey, null);
        openssl_sign($jsonBody, $signature, $key, OPENSSL_ALGO_SHA256);  
        $xSign = base64_encode($signature);

        $this->logData['request']['x-sign'] = $xSign;
    
        $url = $this->baseUri . $path;    

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => "",
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => $jsonBody,
            CURLOPT_HTTPHEADER => [
                "accept: application/json",
                "content-type: application/json",
                "x-sign: " . $xSign
            ],
        ]);

        $response = curl_exec($curl);
        $this->logData['response'] = $response;

        $this->logData['curl_getinfo'] = curl_getinfo($curl);
        $httpcode = isset($this->logData['curl_getinfo']['http_code']) ? $this->logData['curl_getinfo']['http_code'] : null;
        $this->logData['curl_getinfo']['curl_error'] = curl_error($curl);

        if ($response === false) {
            $errorCode = curl_errno($curl);
            $errorMessage = curl_error($curl);

            if ($errorCode === CURLE_OPERATION_TIMEDOUT) {
                throw new \Exception(
                    'Novapay response: time out (' . $errorMessage . ')'
                );
            } else {
                // Handle other cURL errors (e.g., DNS failure, SSL error)
                throw new \Exception(
                    'Novapay response: ' . $errorCode . '(' . $errorMessage . ')'
                );
            }
        }

        if ($httpcode == 400) {
            $responseData = json_decode($response, true, 512);

            $type = isset($responseData['type']) ? $responseData['type'] : 'Type undefied';
            $error = isset($responseData['error']) ? $responseData['error'] : 'Unknown error';
            $description = isset($responseData['description']) ? $responseData['description'] : 'Unknown descr';
            $code = isset($responseData['code']) ? $responseData['code'] : 'Unknown code';
            $error = 'Помилка ' . $type . ': (' . $code . ':' . $error . ')' . $description;

            if ('validation' === $type) {
                $errors = $responseData['errors'] ?? [];
                $errorMessages = array_map(
                    function($e) {
                        $code = isset($e['code']) ? $e['code'] : 'Unknown code';
                        $message = isset($e['message']) ? $e['message'] : 'Unknown msg';
                        $path = isset($e['path']) ? $e['path'] : '';
                        return $message . '(' . $code . ':' . $path . ')';
                    }, $errors);
                $error = implode('; ', $errorMessages);
                $error = 'Помилки валідаціїї: ' . $error;
            }

            throw new \Exception($error);
        }

        if ($httpcode > 400) {
            throw new \Exception(
                'Novapay response: ' 
                . $this->logData['curl_getinfo']['curl_error'] 
                . ' (' 
                . $httpcode 
                . ')'
            );
        }

        try {
            $responseData = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \Exception(
                'Novapay response: invalid response' . '(' . $e->getMessage() . ')'
            );
        } 

        return $responseData ?? [];
    }

    public function handlePostback()
    {
        $this->logData['postback'] = [];
        
        $jsonData = file_get_contents('php://input');
        $this->logData['postback']['body'] = $jsonData; 

        $headers = apache_request_headers();
        $headers = array_change_key_case($headers,  CASE_LOWER);
        $this->logData['postback']['headers'] = $headers;

        $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
        $this->logData['postback']['method'] = $method;
        $httpCode = isset($_SERVER['REDIRECT_STATUS']) ? $_SERVER['REDIRECT_STATUS'] : 200;
        $this->logData['postback']['code'] = $httpCode;
        $protocol = isset($_SERVER['SERVER_PROTOCOL']) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';
        $this->logData['postback']['protocol'] = $protocol;


        if ('POST' !== strtoupper($method)) {
            $this->logData['postback']['error'] = 'No post request';
            throw new \Exception('Missing x-sign header');
        }

        $signature = $headers['x-sign-v2'] ?? null;
        if (!$signature) {
            $this->logData['postback']['error'] = 'Missing x-sign-v2 header';
            throw new \Exception('Missing x-sign-v2 header');
        }

        $key = openssl_pkey_get_public($this->publicKey);
        $isValid = openssl_verify($jsonData, base64_decode($signature), $key, OPENSSL_ALGO_SHA256);

        if ($isValid !== 1) {
            $this->logData['postback']['error'] = 'Invalid signature';
            throw new \Exception('Invalid signature');
        }

        $responseData = json_decode($jsonData, true, 512);

        $reposnseDataPrepared = [];
        
        if (empty($responseData['id'])) {
            $this->logData['postback']['error'] = 'Session id is missing';
            throw new \Exception('Session id is missing');
        }
        $reposnseDataPrepared['id'] = $responseData['id'];

        if (empty($responseData['status'])) {
            $this->logData['postback']['error'] = 'Status is missing';
            throw new \Exception('Status is missing');
        }
        $reposnseDataPrepared['status'] = strtolower($responseData['status']); 
        if ($responseData['status'] === 'processing_hold_completion') {
            $reposnseDataPrepared['status'] = 'holded';
        }

        return $reposnseDataPrepared;   
    }

    public function getFormattedLogData()
    {
        return json_encode($this->logData);
    }
}
