<?php

namespace ChkltLabs\Plaid;

use Psr\Http\Message\ResponseInterface;

final class Download
{
	/** Copy from the current body position. The caller owns both streams.
	 * The destination must be an open, writable PHP stream resource.
	 */
	public static function toStream(
		#[\SensitiveParameter] ResponseInterface $response,
		#[\SensitiveParameter] mixed $destination,
		int $maxBytes = 52428800,
	): int {
		if (!\is_resource($destination) || \get_resource_type($destination) !== 'stream' || $maxBytes < 1) {
			throw new \InvalidArgumentException('Expected an open stream and a positive byte limit.');
		}
		if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
			throw new \RuntimeException('Expected a successful Plaid download.');
		}
		$stream = $response->getBody();
		$total = 0;
		while (!$stream->eof()) {
			$chunk = $stream->read(\min(65536, $maxBytes - $total) ?: 1);
			if ($chunk === '' && !$stream->eof()) {
				throw new \RuntimeException('Download stalled.');
			}
			$total += \strlen($chunk);
			if ($total > $maxBytes) {
				throw new \LengthException('Download exceeds the byte limit.');
			}
			while ($chunk !== '') {
				$written = @\fwrite($destination, $chunk);
				if ($written === false || $written === 0) {
					throw new \RuntimeException('Cannot write download.');
				}
				$chunk = \substr($chunk, $written);
			}
		}
		return $total;
	}

	/** Publish a private local file atomically. Never overwrite an existing destination. */
	public static function toFile(
		#[\SensitiveParameter] ResponseInterface $response,
		#[\SensitiveParameter] string $path,
		int $maxBytes = 52428800,
	): int {
		$directory = \realpath(\dirname($path));
		if ($directory === false || !\is_dir($directory) || \str_contains($path, '://')) {
			throw new \InvalidArgumentException('Use an existing local directory.');
		}
		$temp = @\tempnam($directory, '.plaid-');
		if ($temp === false) {
			throw new \RuntimeException('Cannot create a temporary file.');
		}
		try {
			$stream = @\fopen($temp, 'wb');
			if ($stream === false) {
				throw new \RuntimeException('Cannot open a temporary file.');
			}
			try {
				$size = self::toStream($response, $stream, $maxBytes);
				if (!\fflush($stream)) {
					throw new \RuntimeException('Cannot flush download.');
				}
			} finally {
				\fclose($stream);
			}
			if (!@\link($temp, $path)) {
				throw new \RuntimeException('Cannot publish download to a new file.');
			}
			return $size;
		} finally {
			@\unlink($temp);
		}
	}
}
