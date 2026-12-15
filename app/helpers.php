<?php

if (! function_exists('getBaseUrl')) {
    function getBaseUrl(): string
    {
        return (string) env('FRONTEND_URL', 'http://localhost:3000/');
    }
}
