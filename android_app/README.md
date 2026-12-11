# cabsisem_mobile

A new Flutter project.

## Getting Started

This project is a starting point for a Flutter application.

A few resources to get you started if this is your first Flutter project:

- [Learn Flutter](https://docs.flutter.dev/get-started/learn-flutter)
- [Write your first Flutter app](https://docs.flutter.dev/get-started/codelab)
- [Flutter learning resources](https://docs.flutter.dev/reference/learning-resources)

For help getting started with Flutter development, view the
[online documentation](https://docs.flutter.dev/), which offers tutorials,
samples, guidance on mobile development, and a full API reference.



### 2. Cómo generar el APK
Desde la carpeta del proyecto 

- Release (el que repartes):

flutter build apk --release

- Debug (para pruebas rápidas):

flutter build apk --debug




$env:FLUTTER_ROOT='C:\flutter'; $env:PUB_CACHE="$env:LOCALAPPDATA\Pub\Cache"; & 'C:\flutter\bin\cache\dart-sdk\bin\dart.exe' 'C:\flutter\bin\cache\flutter_tools.snapshot' build apk --release