[Setup]
AppId=PlannerVaultViewer.BenchmarkSchoolSystem
AppName=BMSS Planner Viewer
AppVersion={#ViewerVersion}
AppPublisher=Benchmark School System
DefaultDirName={localappdata}\Programs\BMSS Planner Viewer
DefaultGroupName=PlannerVault Viewer
DisableProgramGroupPage=yes
DisableFinishedPage=yes
PrivilegesRequired=lowest
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0.19041
OutputDir={#OutputPath}
OutputBaseFilename=PlannerVaultViewerSetup
Compression=lzma2/fast
SolidCompression=yes
WizardStyle=modern
UninstallDisplayIcon={app}\PlannerVaultViewer.exe

[Files]
Source: "{#PublishPath}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

[InstallDelete]
Type: files; Name: "{userprograms}\PlannerVault Viewer\PlannerVault Viewer.lnk"
Type: dirifempty; Name: "{userprograms}\PlannerVault Viewer"

[Registry]
Root: HKCU; Subkey: "Software\Classes\plannervault"; ValueType: string; ValueData: "URL:PlannerVault Protocol"; Flags: uninsdeletekey
Root: HKCU; Subkey: "Software\Classes\plannervault"; ValueType: string; ValueName: "URL Protocol"; ValueData: ""
Root: HKCU; Subkey: "Software\Classes\plannervault\DefaultIcon"; ValueType: string; ValueData: "{app}\PlannerVaultViewer.exe,0"
Root: HKCU; Subkey: "Software\Classes\plannervault\shell\open\command"; ValueType: string; ValueData: """{app}\PlannerVaultViewer.exe"" ""%1"""

[Code]
function InitializeSetup(): Boolean;
var
  Version: String;
  Key: String;
begin
  Key := 'SOFTWARE\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}';
  Result := (RegQueryStringValue(HKLM32, Key, 'pv', Version) and (Version <> '') and (Version <> '0.0.0.0')) or
            (RegQueryStringValue(HKCU, Key, 'pv', Version) and (Version <> '') and (Version <> '0.0.0.0'));
  if not Result then
    MsgBox('Install the Microsoft Edge WebView2 Runtime using the link on the PlannerVault download page, then open setup again.',
      mbError, MB_OK);
end;
