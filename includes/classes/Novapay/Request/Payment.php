<?php

namespace Novapay\Api\Request;

class Payment
{
    private $dataPrepared = [];
    private $fields = [
        'merchant_id' => 'required',
        'session_id' => 'required',
        'amount' => 'required',
        'external_id' => 'optional',
        'use_hold' => 'requiredBool',
        'products' => 'optionalProducts'
    ];

    private $productsField = [
        'description' => 'required',
        'count' => 'requiredInt',
        'price' => 'requiredFloat'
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

    private function optionalProducts($datum = [])
    {
        if (empty($datum)) {
            return null;
        }
        
        $productsPrepared = [];
        foreach($datum as $product) {
            $productPrepared = [];
            foreach($this->productsField as $key => $methodName) {
                $datum = isset($product[$key]) ? $product[$key] : null;
                try {
                    $productPrepared[$key] = $this->{$methodName}($datum);
                } catch (\Exception $e) {
                    throw new \Exception($key . ' ' . $e->getMessage());
                }
            }
            $productsPrepared[] = $productPrepared;
        }

        return $productsPrepared;
    }

    private function requiredInt($datum = '')
    {
        if (empty($datum)) {
            throw new \Exception('required');
        }

        $intValDatum = intval($datum);

        if (0 == $intValDatum) {
            return 1;
        }

        return $intValDatum;
    }



    private function requiredFloat($datum = '')
    {
        if (empty($datum)) {
            throw new \Exception('required');
        }

        $intValDatum = floatval($datum);

        if (0 == $intValDatum) {
            return 0.1;
        }

        return $intValDatum;
    }

    private function requiredBool($datum) {
        if (!is_bool($datum)) {
            throw new \Exception('bool required');
        }

        return $datum;
    }
}