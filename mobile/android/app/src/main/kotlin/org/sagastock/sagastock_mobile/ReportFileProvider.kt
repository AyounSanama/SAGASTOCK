package org.sagastock.sagastock_mobile

import android.content.ContentProvider
import android.content.ContentValues
import android.content.Context
import android.database.Cursor
import android.database.MatrixCursor
import android.net.Uri
import android.os.Environment
import android.os.ParcelFileDescriptor
import android.provider.OpenableColumns
import java.io.File
import java.io.FileNotFoundException

/**
 * Pour les anciens Android (avant la version 10) seulement :
 * prête un rapport enregistré à une autre application (Excel, Word, lecteur PDF),
 * en lecture seule, sans donner accès au reste du téléphone.
 */
class ReportFileProvider : ContentProvider() {

    /** Rien à préparer au démarrage. */
    override fun onCreate(): Boolean = true

    /** Trouve le fichier demandé, seulement dans le dossier des rapports. */
    private fun fileFor(uri: Uri): File {
        val context = context ?: throw FileNotFoundException()
        val name = uri.lastPathSegment ?: throw FileNotFoundException()
        val folder = folder(context).canonicalFile
        val file = File(folder, name).canonicalFile
        if (file.parentFile != folder || !file.isFile) throw FileNotFoundException(name)
        return file
    }

    /** Ouvre le fichier en lecture seule. */
    override fun openFile(uri: Uri, mode: String): ParcelFileDescriptor =
        ParcelFileDescriptor.open(fileFor(uri), ParcelFileDescriptor.MODE_READ_ONLY)

    /** Le type du fichier, d'après la fin de son nom. */
    override fun getType(uri: Uri): String? = when (uri.lastPathSegment?.substringAfterLast('.', "")) {
        "xlsx" -> "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
        "docx" -> "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
        "csv" -> "text/csv"
        "pdf" -> "application/pdf"
        else -> "application/octet-stream"
    }

    /** Donne le nom et la taille du fichier aux autres applications. */
    override fun query(
        uri: Uri,
        projection: Array<out String>?,
        selection: String?,
        selectionArgs: Array<out String>?,
        sortOrder: String?,
    ): Cursor {
        val file = fileFor(uri)
        val columns = projection ?: arrayOf(OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE)
        val cursor = MatrixCursor(columns)
        cursor.addRow(columns.map<String, Any?> { column ->
            when (column) {
                OpenableColumns.DISPLAY_NAME -> file.name
                OpenableColumns.SIZE -> file.length()
                else -> null
            }
        }.toTypedArray())
        return cursor
    }

    /** Personne ne peut ajouter de fichier par ici. */
    override fun insert(uri: Uri, values: ContentValues?): Uri? = null

    /** Personne ne peut effacer de fichier par ici. */
    override fun delete(uri: Uri, selection: String?, selectionArgs: Array<out String>?): Int = 0

    /** Personne ne peut changer de fichier par ici. */
    override fun update(
        uri: Uri,
        values: ContentValues?,
        selection: String?,
        selectionArgs: Array<out String>?,
    ): Int = 0

    companion object {
        /** Le dossier des rapports : Téléchargements de l'application, puis PharmaCare. */
        fun folder(context: Context): File =
            File(context.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS) ?: context.filesDir, "PharmaCare")

        /** L'adresse « content:// » d'un rapport enregistré. */
        fun uriFor(context: Context, name: String): Uri =
            Uri.Builder()
                .scheme("content")
                .authority(context.packageName + ".reports")
                .appendPath(name)
                .build()
    }
}
