<?php

namespace Novapay\Api\Request;

class CompleteHold
{
    private $dataPrepared = [];
    private $fields = [
        'merchant_id' => 'required',
        'session_id' => 'required',
        'amount' => 'optional',
        'operations' => 'optional'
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
}