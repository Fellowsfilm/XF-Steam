<?php

namespace VersoBit\XFSteam;

use XF\AddOn\AbstractSetup;

class Setup extends AbstractSetup
{
	public function install(array $stepParams = [])
	{
	}

	public function upgrade(array $stepParams = [])
	{
	}

	public function uninstall(array $stepParams = [])
	{
		$this->app->simpleCache()->deleteSet('VersoBit/XFSteam');
	}
}
