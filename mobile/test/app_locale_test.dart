import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sagastock_mobile/src/core/localization/app_locale.dart';
import 'package:sagastock_mobile/src/core/localization/app_texts.dart';

void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));
  tearDown(() => AppLocale.apply('fr'));

  test(
    'on passe du français à l’anglais, et une langue inconnue donne le français',
    () {
      AppLocale.apply('fr');
      expect(tr('Paramètres'), 'Paramètres');

      AppLocale.apply('en');
      expect(AppLocale.current.value.languageCode, 'en');
      expect(tr('Paramètres'), 'Settings');
      // Sans traduction connue, on garde le français.
      expect(tr('Texte jamais traduit'), 'Texte jamais traduit');

      AppLocale.apply('es');
      expect(AppLocale.current.value.languageCode, 'fr');
    },
  );
}
