; Installer for one person, no administrator password needed. makensis setup.nsi  (files in .\out, MicrosoftEdgeWebview2Setup.exe beside this file)
Unicode true
!include MUI2.nsh
!include LogicLib.nsh
Name "Studio Gallery"
OutFile "StudioGallery-Windows-Setup.exe"
InstallDir "$LOCALAPPDATA\Programs\Studio Gallery"
RequestExecutionLevel user
SetCompressor /SOLID lzma
BrandingText "studiogallery.in"
VIProductVersion 1.0.0.0
VIAddVersionKey ProductName "Studio Gallery"
VIAddVersionKey FileDescription "Studio Gallery Setup"
VIAddVersionKey FileVersion "1.0.0"
VIAddVersionKey LegalCopyright "studiogallery.in"
!define MUI_ICON "..\icon.ico"
!define MUI_UNICON "..\icon.ico"
!define MUI_FINISHPAGE_RUN "$INSTDIR\StudioGallery.exe"
!define MUI_FINISHPAGE_RUN_TEXT "Open Studio Gallery"
!insertmacro MUI_PAGE_INSTFILES
!insertmacro MUI_PAGE_FINISH
!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES
!insertmacro MUI_LANGUAGE "English"
!define UN "Software\Microsoft\Windows\CurrentVersion\Uninstall\StudioGallery"
Section
  nsExec::Exec 'taskkill /IM StudioGallery.exe'
  Sleep 600
  SetOutPath "$INSTDIR"
  File /r "out\*.*"
  ; the web engine of Windows: only if this computer does not have it
  ReadRegStr $0 HKLM "SOFTWARE\WOW6432Node\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}" "pv"
  ${If} $0 == ""
    ReadRegStr $0 HKCU "Software\Microsoft\EdgeUpdate\Clients\{F3017226-FE2A-4295-8BDF-00C3A9A7E4C5}" "pv"
  ${EndIf}
  ${If} $0 == ""
  ${OrIf} $0 == "0.0.0.0"
    DetailPrint "Adding Microsoft Edge WebView2..."
    InitPluginsDir
    File "/oname=$PLUGINSDIR\wv.exe" "MicrosoftEdgeWebview2Setup.exe"
    ExecWait '"$PLUGINSDIR\wv.exe" /silent /install'
  ${EndIf}
  CreateShortcut "$SMPROGRAMS\Studio Gallery.lnk" "$INSTDIR\StudioGallery.exe"
  CreateShortcut "$DESKTOP\Studio Gallery.lnk" "$INSTDIR\StudioGallery.exe"
  WriteUninstaller "$INSTDIR\Uninstall.exe"
  WriteRegStr HKCU "${UN}" "DisplayName" "Studio Gallery"
  WriteRegStr HKCU "${UN}" "DisplayVersion" "1.0.0"
  WriteRegStr HKCU "${UN}" "Publisher" "studiogallery.in"
  WriteRegStr HKCU "${UN}" "DisplayIcon" "$INSTDIR\StudioGallery.exe"
  WriteRegStr HKCU "${UN}" "UninstallString" '"$INSTDIR\Uninstall.exe"'
  WriteRegStr HKCU "${UN}" "QuietUninstallString" '"$INSTDIR\Uninstall.exe" /S'
  WriteRegDWORD HKCU "${UN}" "NoModify" 1
  WriteRegDWORD HKCU "${UN}" "NoRepair" 1
SectionEnd
Section Uninstall
  nsExec::Exec 'taskkill /IM StudioGallery.exe'
  Sleep 600
  Delete "$SMPROGRAMS\Studio Gallery.lnk"
  Delete "$DESKTOP\Studio Gallery.lnk"
  Delete "$INSTDIR\StudioGallery.exe"
  Delete "$INSTDIR\StudioGallery.exe.config"
  Delete "$INSTDIR\Microsoft.Web.WebView2.*"
  RMDir /r "$INSTDIR\runtimes"
  Delete "$INSTDIR\Uninstall.exe"
  RMDir "$INSTDIR"
  RMDir /r "$LOCALAPPDATA\Studio Gallery"
  DeleteRegKey HKCU "${UN}"
SectionEnd
