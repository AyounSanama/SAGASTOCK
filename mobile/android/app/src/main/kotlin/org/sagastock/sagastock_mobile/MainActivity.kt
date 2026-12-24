package org.sagastock.sagastock_mobile

import android.content.ActivityNotFoundException
import android.content.ContentValues
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.os.Handler
import android.os.Looper
import android.provider.MediaStore
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.File

/**
 * L'écran principal de l'application.
 * Il ouvre aussi un petit « canal » pour que l'application puisse
 * enregistrer un rapport dans Téléchargements/PharmaCare, puis l'ouvrir.
 */
class MainActivity : FlutterActivity() {

    /** Branche le canal des rapports quand Flutter démarre. */
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, CHANNEL)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "saveToDownloads" -> {
                        val name = call.argument<String>("name")
                        val mime = call.argument<String>("mime") ?: "application/octet-stream"
                        val bytes = call.argument<ByteArray>("bytes")
                        if (name.isNullOrBlank() || bytes == null) {
                            result.error("bad_arguments", "Nom ou contenu manquant.", null)
                            return@setMethodCallHandler
                        }
                        // On écrit à côté, pour ne pas bloquer l'écran.
                        val main = Handler(Looper.getMainLooper())
                        Thread {
                            try {
                                val uri = saveToDownloads(safeName(name), mime, bytes)
                                main.post { result.success(uri.toString()) }
                            } catch (error: Exception) {
                                main.post { result.error("save_failed", error.message, null) }
                            }
                        }.start()
                    }
                    "openFile" -> {
                        val uri = call.argument<String>("uri")
                        val mime = call.argument<String>("mime") ?: "*/*"
                        result.success(uri != null && openFile(Uri.parse(uri), mime))
                    }
                    else -> result.notImplemented()
                }
            }
    }

    /**
     * Range le fichier dans Téléchargements/PharmaCare.
     * Android 10 et plus : par le « MediaStore » (pas besoin de permission).
     * Plus ancien : dans le dossier Téléchargements propre à l'application,
     * partagé ensuite par notre petit ReportFileProvider.
     */
    private fun saveToDownloads(name: String, mime: String, bytes: ByteArray): Uri {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            val values = ContentValues().apply {
                put(MediaStore.MediaColumns.DISPLAY_NAME, name)
                put(MediaStore.MediaColumns.MIME_TYPE, mime)
                put(MediaStore.MediaColumns.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS + "/PharmaCare")
                put(MediaStore.MediaColumns.IS_PENDING, 1)
            }
            val resolver = contentResolver
            val uri = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values)
                ?: throw IllegalStateException("Téléchargements indisponible.")
            try {
                resolver.openOutputStream(uri)?.use { it.write(bytes) }
                    ?: throw IllegalStateException("Fichier impossible à écrire.")
                values.clear()
                values.put(MediaStore.MediaColumns.IS_PENDING, 0)
                resolver.update(uri, values, null, null)
            } catch (error: Exception) {
                resolver.delete(uri, null, null)
                throw error
            }
            return uri
        }
        val folder = ReportFileProvider.folder(this)
        folder.mkdirs()
        File(folder, name).writeBytes(bytes)
        return ReportFileProvider.uriFor(this, name)
    }

    /** Ouvre le fichier avec une autre application. Rend false si aucune ne sait. */
    private fun openFile(uri: Uri, mime: String): Boolean {
        val intent = Intent(Intent.ACTION_VIEW).apply {
            setDataAndType(uri, mime)
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        }
        return try {
            startActivity(intent)
            true
        } catch (error: ActivityNotFoundException) {
            false
        } catch (error: SecurityException) {
            false
        }
    }

    /** Garde un nom de fichier simple (pas de « / » qui changerait de dossier). */
    private fun safeName(name: String): String =
        name.replace(Regex("[\\\\/:*?\"<>|]"), "-").ifBlank { "rapport" }

    companion object {
        /** Le nom du canal, le même que dans report_file_saver.dart. */
        private const val CHANNEL = "org.sagastock/report_files"
    }
}
