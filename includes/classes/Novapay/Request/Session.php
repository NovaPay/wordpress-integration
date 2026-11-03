<?php

namespace Novapay\Api\Request;

class Session
{
    private $dataPrepared = [];
    private $fields = [
        'merchant_id' => 'required',
        'client_first_name' => 'optional',
        'client_last_name' => 'optional',
        'client_patronymic' => 'optional',
        'client_phone' => 'validateAndPreparePhone',
        'client_email' => 'optionalIfNotEmailSkip',
        'metadata' => 'optional',
        'callback_url' => 'optionalMaxLenght255',
        'success_url' => 'optionalMaxLenght255',
        'fail_url' => 'optionalMaxLenght255',
        'success_redirect_timeout' => 'optionalInt'
    ];

    public function __construct($data = [])
    {
        foreach($this->fields as $key => $methodName) {

            $datum = isset($data[$key]) ? $data[$key] : null;

            try {
                $this->dataPrepared[$key] = $this->{$methodName}($datum);
            } catch (\Exception $e) {
                throw new \Exception($key . ' ' . $e->getMessage());
            }
        }

        $this->dataPrepared = array_filter($this->dataPrepared);
        // $this->dataPrepared['client_patronymic'] = isset($data['client_patronymic']) ? $data['client_patronymic'] : null;
        // $this->dataPrepared['success_redirect_timeout'] = isset($this->dataPrepared['success_redirect_timeout']) ? $this->dataPrepared['success_redirect_timeout'] : 5;
    }

    public function jsonSerialize()
    {
        return json_encode($this->dataPrepared, JSON_UNESCAPED_UNICODE);
    }

    private function required($datum = '')
    {
        if (empty($datum)) {
            throw new \Exception('required');
        }

        return $datum;
    }

    private function optional($datum = '')
    {
        if (empty($datum)) {
            return null;
        }

        return $datum;
    }

    private function validateAndPreparePhone($phoneStr = '')
    {
        $ukrNumberStr = preg_replace('/[^0-9]/', '', $phoneStr);

        $validPhoneNumber = false;

        if (strpos($ukrNumberStr, '380') !== 0 && strlen($ukrNumberStr) === 9) {
            $validPhoneNumber = true;
            $ukrNumberStr = "380" . $ukrNumberStr;
        }
        if (!$validPhoneNumber && strpos($ukrNumberStr, '38') !== 0 && strlen($ukrNumberStr) === 10) {
            $validPhoneNumber = true;
            $ukrNumberStr = "38" . $ukrNumberStr;
        }
        if (!$validPhoneNumber && strpos($ukrNumberStr, '3') !== 0 && strlen($ukrNumberStr) === 11) {
            $validPhoneNumber = true;
            $ukrNumberStr = "3" . $ukrNumberStr;
        }
        if(!$validPhoneNumber && strlen($ukrNumberStr) === 12 && strpos($ukrNumberStr, '380') === 0) {
            $validPhoneNumber = true;
        }

        if(!$validPhoneNumber) {
            throw new \Exception('NovaPay: not valid phone number. Phone number format is +380XXXXXXXXX');
        }

        $ukrNumberStr = "+" . $ukrNumberStr;

        return $ukrNumberStr;
    }

    private function optionalIfNotEmailSkip($emailStr = '')
    {
        if (empty($emailStr)) {
            return null;
        }

        $emailStr = trim($emailStr);

        if (filter_var($emailStr, FILTER_VALIDATE_EMAIL)) {
            return $emailStr;
        }

        return null;
    }

    private function optionalMaxLenght255($datum = '')
    {
        if (empty($datum)) {
            return null;
        }

        if (mb_strlen($datum) > 255) {
            throw new \Exception('max lenght 255');
        }

        return $datum;
    }

    private function optionalInt($datum = '')
    {
        if (empty($datum)) {
            return null;
        }

        return intval($datum);
    }
}