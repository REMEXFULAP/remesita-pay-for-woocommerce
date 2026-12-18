<?php

defined('ABSPATH') || exit;

use Remesita\Exceptions\RemesitaException;
use Remesita\Http\HttpResponse;
use Remesita\Http\HttpTransportInterface;

/**
 * HTTP transport adapter delegating SDK requests through WordPress wp_remote_request().
 */
class Remesita_WP_Http_Transport implements HttpTransportInterface
{
    /**
     * @param array<string, string> $headers
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): HttpResponse
    {
        $args = array(
            'method'      => strtoupper($method),
            'headers'     => $headers,
            'timeout'     => max(5, (int) ceil($timeout)),
            'redirection' => 5,
            'httpversion' => '1.1',
            'blocking'    => true,
        );

        if ($body !== null && $body !== '') {
            $args['body'] = $body;
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            throw new RemesitaException(
                sprintf('WordPress HTTP transport error: %s', $response->get_error_message()),
                0
            );
        }

        $statusCode = (int) wp_remote_retrieve_response_code($response);
        $rawHeaders = wp_remote_retrieve_headers($response);
        $normalizedHeaders = array();

        if ($rawHeaders instanceof \Traversable || is_array($rawHeaders)) {
            foreach ($rawHeaders as $key => $value) {
                if (is_array($value)) {
                    $normalizedHeaders[strtolower((string) $key)] = implode(', ', $value);
                } else {
                    $normalizedHeaders[strtolower((string) $key)] = (string) $value;
                }
            }
        }

        $rawBody = (string) wp_remote_retrieve_body($response);

        return new HttpResponse($statusCode, $normalizedHeaders, $rawBody);
    }
}
