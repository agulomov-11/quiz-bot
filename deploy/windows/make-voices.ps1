# Makes page/ovoz/*.mp3 from page/ovoz/royxat.txt (one English text per line) with the Windows voice "Zira" (en-US).
# Existing files are kept: delete an mp3 to make it again. Run: powershell -ExecutionPolicy Bypass -File deploy\windows\make-voices.ps1
# File name = text in lower case, only a-z 0-9, spaces become "-". The same rule is in PageApi::sound().
param([string]$Voice = 'Microsoft Zira Desktop', [int]$Rate = -3)
$ErrorActionPreference = 'Stop'
$dir = Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'page\ovoz'
$say = @{ 'read' = 'reed' } # spelled so that the voice says it right
# Words that are clearer at another speed (checked with speech recognition), the rest use $Rate
$speed = @{}
'elephant', 'bird', 'dog', 'robot', 'cake', 'duck', 'dance' | ForEach-Object { $speed[$_] = -2 }
'father', 'family', 'friend', 'fish', 'feet', 'fly', 'teddy bear', 'eye', 'toy', 'bike', 'rubber', 'egg', 'sleep', 'ear', 'ears', 'book', 'bag', 'eight', 'dad', 'red', 'swim', 'Open your book.', 'computer', 'Happy birthday!', 'cousin', 'legs', 'leg', 'Close your book.', 'long', 'I can''t swim.', 'I can''t run.' | ForEach-Object { $speed[$_] = -4 }
'Thank you!', 'two', 'five', 'pen', 'school', 'computer game', 'my family', 'living room', 'hear', 'clean', 'cheese', 'crocodile' | ForEach-Object { $speed[$_] = -5 }
'run', 'Stand up.', 'Have you got a ball?' | ForEach-Object { $speed[$_] = -6 }

Add-Type -AssemblyName System.Speech
Add-Type -AssemblyName System.Runtime.WindowsRuntime
[void][Windows.Storage.StorageFile, Windows.Storage, ContentType = WindowsRuntime]
[void][Windows.Media.Transcoding.MediaTranscoder, Windows.Media, ContentType = WindowsRuntime]
[void][Windows.Media.MediaProperties.MediaEncodingProfile, Windows.Media, ContentType = WindowsRuntime]
$methods = [System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 }
$asOp  = $methods | Where-Object { $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' }
$asAct = $methods | Where-Object { $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncActionWithProgress`1' }
function Wait-Op($op, [type]$type) { $t = $asOp.MakeGenericMethod($type).Invoke($null, @($op)); $t.Wait(); $t.Result }

$tmp = Join-Path $env:TEMP ('voices-' + [guid]::NewGuid())
[void](New-Item -ItemType Directory $tmp)
$speech = New-Object System.Speech.Synthesis.SpeechSynthesizer
$made = 0
try {
    $speech.SelectVoice($Voice)
    $folder  = Wait-Op ([Windows.Storage.StorageFolder]::GetFolderFromPathAsync($dir)) ([Windows.Storage.StorageFolder])
    $media   = New-Object Windows.Media.Transcoding.MediaTranscoder
    $profile = [Windows.Media.MediaProperties.MediaEncodingProfile]::CreateMp3([Windows.Media.MediaProperties.AudioEncodingQuality]::Low)
    $profile.Audio.ChannelCount = 1
    $profile.Audio.Bitrate = 64000
    foreach ($text in Get-Content (Join-Path $dir 'royxat.txt') -Encoding UTF8) {
        $name = (($text.ToLowerInvariant() -replace "'", '') -replace '[^a-z0-9]+', '-').Trim('-')
        if ($name -eq '' -or (Test-Path (Join-Path $dir "$name.mp3"))) { continue }
        $wav = Join-Path $tmp "$name.wav"
        $speech.Rate = $(if ($speed.ContainsKey($text)) { $speed[$text] } else { $Rate })
        $speech.SetOutputToWaveFile($wav)
        $speech.Speak($(if ($say[$text]) { $say[$text] } else { $text }))
        $speech.SetOutputToNull()
        $in   = Wait-Op ([Windows.Storage.StorageFile]::GetFileFromPathAsync($wav)) ([Windows.Storage.StorageFile])
        $out  = Wait-Op ($folder.CreateFileAsync("$name.mp3", [Windows.Storage.CreationCollisionOption]::ReplaceExisting)) ([Windows.Storage.StorageFile])
        $prep = Wait-Op ($media.PrepareFileTranscodeAsync($in, $out, $profile)) ([Windows.Media.Transcoding.PrepareTranscodeResult])
        if (-not $prep.CanTranscode) { throw "$name : $($prep.FailureReason)" }
        $asAct.MakeGenericMethod([double]).Invoke($null, @($prep.TranscodeAsync())).Wait()
        $made++
    }
} finally {
    $speech.Dispose()
    Remove-Item $tmp -Recurse -Force
}
"made: $made, all: $((Get-ChildItem $dir -Filter *.mp3).Count)"
