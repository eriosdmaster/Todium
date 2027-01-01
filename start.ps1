[CmdletBinding(PositionalBinding=$false)]
param (
	[string]$php = "",
	[switch]$Loop = $false,
	[string]$file = "",
	[string][Parameter(ValueFromRemainingArguments)]$extraPocketMineArgs
)

$phpFlags = @()
if($php -ne ""){
	$binary = $php
}elseif(Test-Path "bin\php\php.exe"){
	$env:PHPRC = ""
	$binary = "bin\php\php.exe"
	# Todium needs the rtc extension (NetherNet), which the bundled PHP carries as a shared module.
	# The extension_dir compiled into that binary is the build machine's, so point it at the one
	# sitting next to the binary, like start.sh does.
	$extDir = Get-ChildItem "bin\php\ext" -Directory -ErrorAction SilentlyContinue | Select-Object -First 1
	if($extDir -ne $null){
		$phpFlags += "-d", ('extension_dir=' + $extDir.FullName)
		if(Test-Path (Join-Path $extDir.FullName "rtc.dll")){
			$phpFlags += "-d", "extension=rtc.dll"
		}
	}
}elseif((Get-Command php -ErrorAction SilentlyContinue)){
	$binary = "php"
}else{
	echo "Couldn't find a PHP binary in system PATH or $pwd\bin\php"
	echo "Please refer to the installation instructions at https://doc.pmmp.io/en/rtfd/installation.html"
	pause
	exit 1
}

if($file -eq ""){
	if(Test-Path "Todium.phar"){
	    $file = "Todium.phar"
	}elseif(Test-Path "PocketMine-MP.phar"){
	    $file = "PocketMine-MP.phar" #upstream artifacts keep working
	}else{
	    echo "Todium.phar not found (nor PocketMine-MP.phar)"
	    echo "Build it with tools/todium-build/build-all.sh"
	    pause
	    exit 1
	}
}

function StartServer{
	$command = "powershell -NoProfile " + $binary + " " + ($phpFlags -join " ") + " " + $file + " " + $extraPocketMineArgs
	iex $command
}

$loops = 0

StartServer

while($Loop){
	if($loops -ne 0){
		echo ("Restarted " + $loops + " times")
	}
	$loops++
	echo "To escape the loop, press CTRL+C now. Otherwise, wait 5 seconds for the server to restart."
	echo ""
	Start-Sleep 5
	StartServer
}