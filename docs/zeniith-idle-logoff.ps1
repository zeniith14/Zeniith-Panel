<#
    Zeniith idle logoff script

    Dove copiarlo sul Domain Controller:
    \\esempio.lan\SYSVOL\esempio.lan\scripts\zeniith-idle-logoff.ps1

    Come lanciarlo da GPO:
    User Configuration > Windows Settings > Scripts (Logon) oppure
    User Configuration > Preferences > Control Panel Settings > Scheduled Tasks

    Comando consigliato:
    powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "\\esempio.lan\SYSVOL\esempio.lan\scripts\zeniith-idle-logoff.ps1" -LogoutAfterSeconds 600 -CheckEverySeconds 30
#>

[CmdletBinding()]
param(
    [ValidateRange(60, 86400)]
    [int] $LogoutAfterSeconds = 600,

    [ValidateRange(10, 3600)]
    [int] $CheckEverySeconds = 30,

    [string] $EventSource = 'ZeniithGPO',

    [ValidateRange(1, 1000)]
    [int] $ForcedLogoffEventId = 999
)

$ErrorActionPreference = 'SilentlyContinue'

Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;

public class ZeniithIdle
{
    [DllImport("user32.dll")]
    static extern bool GetLastInputInfo(ref LASTINPUTINFO plii);

    [StructLayout(LayoutKind.Sequential)]
    public struct LASTINPUTINFO
    {
        public uint cbSize;
        public uint dwTime;
    }

    public static uint GetIdleSeconds()
    {
        LASTINPUTINFO lii = new LASTINPUTINFO();
        lii.cbSize = (uint)Marshal.SizeOf(lii);
        GetLastInputInfo(ref lii);
        return ((uint)Environment.TickCount - lii.dwTime) / 1000;
    }
}
'@

while ($true) {
    $idleSeconds = [ZeniithIdle]::GetIdleSeconds()

    if ($idleSeconds -ge $LogoutAfterSeconds) {
        $message = "Logoff forzato per inattivita: utente $env:USERNAME, dominio $env:USERDOMAIN, PC $env:COMPUTERNAME, inattivo da $idleSeconds secondi"

        eventcreate.exe /ID $ForcedLogoffEventId /L APPLICATION /T INFORMATION /SO $EventSource /D $message | Out-Null

        Start-Sleep -Seconds 2
        shutdown.exe /l
        exit
    }

    Start-Sleep -Seconds $CheckEverySeconds
}
