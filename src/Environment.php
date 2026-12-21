<?php

namespace ChkltLabs\Plaid;

enum Environment: string
{
	case Sandbox = 'sandbox';
	case Production = 'production';

	public function baseUrl(): string
	{
		return "https://{$this->value}.plaid.com/";
	}
}
