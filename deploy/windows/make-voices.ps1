# Makes page/ovoz/*.mp3 from page/ovoz/royxat.txt (one English text per line) with the Windows voice "Hazel" (en-GB).
# Existing files are kept: delete an mp3 to make it again. Run: powershell -ExecutionPolicy Bypass -File deploy\windows\make-voices.ps1
# File name = text in lower case, only a-z 0-9, spaces become "-". The same rule is in PageApi::sound().
param([string]$Voice = 'Microsoft Hazel Desktop', [int]$Rate = -2)
$ErrorActionPreference = 'Stop'
$dir = Join-Path (Split-Path (Split-Path $PSScriptRoot)) 'page\ovoz'
$say = @{ 'read' = 'reed' } # spelled so that the voice says it right
# Hard to hear in Hazel's voice (checked with speech recognition): said by the American voice "Zira", number = speed
$zira = @{ 'banana' = -3; 'moo' = -3; 'doll' = -3; 'teddy bear' = -4; 'eye' = -4; 'nose' = -3; 'mouth' = -3; 'foot' = -3; 'water' = -3; 'ice cream' = -3; 'carrot' = -3
    'tomato' = -3; 'jump' = -3; 'write' = -3; 'eat' = -3; 'toy' = -4; 'I can jump.' = -3; 'Can you swim?' = -3 }
$slow = 'pen', 'rubber', 'bike', 'ear', 'ears', 'egg', 'cake', 'sleep' # Hazel, slower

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
    $folder  = Wait-Op ([Windows.Storage.StorageFolder]::GetFolderFromPathAsync($dir)) ([Windows.Storage.StorageFolder])
    $media   = New-Object Windows.Media.Transcoding.MediaTranscoder
    $profile = [Windows.Media.MediaProperties.MediaEncodingProfile]::CreateMp3([Windows.Media.MediaProperties.AudioEncodingQuality]::Low)
    $profile.Audio.ChannelCount = 1
    $profile.Audio.Bitrate = 64000
    foreach ($text in Get-Content (Join-Path $dir 'royxat.txt') -Encoding UTF8) {
        $name = (($text.ToLowerInvariant() -replace "'", '') -replace '[^a-z0-9]+', '-').Trim('-')
        if ($name -eq '' -or (Test-Path (Join-Path $dir "$name.mp3"))) { continue }
        $wav = Join-Path $tmp "$name.wav"
        $speech.SelectVoice($(if ($zira.ContainsKey($text)) { 'Microsoft Zira Desktop' } else { $Voice }))
        $speech.Rate = $(if ($zira.ContainsKey($text)) { $zira[$text] } elseif ($slow -contains $text) { -5 } else { $Rate })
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
