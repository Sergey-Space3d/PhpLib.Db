<?php
// Copyright 2005-2026 Sergey Shustov.
// License: GPL v2.  See License.txt.

/** Provides optional alias to entity name, for presentation purposes */
class CDbLabel
{
    protected $camelCase;
    protected $camelCasePlural;
    protected $upperCase;
    protected $upperCasePlural;
    protected $lowerCase;
    protected $lowerCasePlural;

    /** The constructor */
    public function __construct($label, $plural=null)
    {
        $label = ucwords($label);
        if (!$plural) $plural = "{$label}s";

        $this->camelCase = $label;
        $this->camelCasePlural = $plural;
        $this->upperCase = strtoupper($label);
        $this->upperCasePlural = strtoupper($plural);
        $this->lowerCase = strtolower($label);
        $this->lowerCasePlural = strtolower($plural);
    }
    
    /** Returns camelcase label */
    public function camel($plural=null) { return $plural ? $this->camelCasePlural : $this->camelCase; }

    /** Returns uppercase label */
    public function upper($plural=null) { return $plural ? $this->upperCasePlural : $this->upperCase; }

    /** Returns lowercase label */
    public function lower($plural=null) { return $plural ? $this->lowerCasePlural : $this->lowerCase; }

    /** Returns camelcase */
    public function __toString() { return $this->camelCase; }
}
?>