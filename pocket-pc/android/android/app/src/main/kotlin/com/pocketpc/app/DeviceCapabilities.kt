package com.pocketpc.app

import android.app.Activity
import android.app.ActivityManager
import android.content.Context
import android.media.MediaCodecList
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.os.Build
import android.util.DisplayMetrics

/**
 * Reads the phone's real hardware/network capabilities. These only decide how heavy a desktop
 * *stream* the phone can decode; they never change the cloud PC's own CPU or RAM.
 */
object DeviceCapabilities {
    const val CHANNEL = "pocketpc/device"

    fun collect(activity: Activity): Map<String, Any?> {
        val am = activity.getSystemService(Context.ACTIVITY_SERVICE) as ActivityManager
        val mem = ActivityManager.MemoryInfo()
        am.getMemoryInfo(mem)

        val metrics = DisplayMetrics()
        val (width, height) = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            val b = activity.windowManager.maximumWindowMetrics.bounds
            Pair(b.width(), b.height())
        } else {
            @Suppress("DEPRECATION")
            activity.windowManager.defaultDisplay.getRealMetrics(metrics)
            Pair(metrics.widthPixels, metrics.heightPixels)
        }

        val decoders = MediaCodecList(MediaCodecList.REGULAR_CODECS).codecInfos
            .filter { !it.isEncoder }
            .flatMap { it.supportedTypes.toList() }
            .filter { it.startsWith("video/") }
            .distinct()
            .sorted()

        val cm = activity.getSystemService(Context.CONNECTIVITY_SERVICE) as ConnectivityManager
        val caps = cm.getNetworkCapabilities(cm.activeNetwork)
        val transport = when {
            caps == null -> "none"
            caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) -> "wifi"
            caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) -> "cellular"
            caps.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET) -> "ethernet"
            else -> "other"
        }

        return mapOf(
            "manufacturer" to Build.MANUFACTURER,
            "model" to Build.MODEL,
            "android_sdk" to Build.VERSION.SDK_INT,
            "cpu_abi" to (Build.SUPPORTED_ABIS.firstOrNull() ?: "unknown"),
            "cpu_cores" to Runtime.getRuntime().availableProcessors(),
            "total_ram_mb" to (mem.totalMem / (1024 * 1024)).toInt(),
            "available_ram_mb" to (mem.availMem / (1024 * 1024)).toInt(),
            "low_ram_device" to am.isLowRamDevice,
            "screen_width" to minOf(width, height),
            "screen_height" to maxOf(width, height),
            "screen_density" to activity.resources.displayMetrics.densityDpi,
            "video_codecs" to decoders,
            "network_transport" to transport,
            "downlink_kbps" to (caps?.linkDownstreamBandwidthKbps ?: 0),
            "uplink_kbps" to (caps?.linkUpstreamBandwidthKbps ?: 0),
        )
    }
}
