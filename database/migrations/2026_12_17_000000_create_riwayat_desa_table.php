<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('riwayat_desa', function (Blueprint $table) {
            $table->id();
            // tbl_regions.id bertipe int signed; FK harus sama tipenya
            $table->integer('region_id')->nullable()->index();
            $table->string('kode_desa', 15)->index();
            $table->string('aksi', 10);
            $table->string('nama_lama', 80)->nullable();
            $table->string('nama_baru', 80);
            $table->string('kode_desa_lama', 15)->nullable();
            $table->string('kode_desa_baru', 15);
            $table->string('jenis_peraturan', 100)->nullable();
            $table->string('nomor_peraturan', 100)->nullable();
            $table->date('tanggal_peraturan')->nullable();
            $table->text('keterangan_peraturan')->nullable();
            $table->string('berkas_path', 255)->nullable();
            $table->string('berkas_nama_asli', 255)->nullable();
            $table->string('berkas_mime', 100)->nullable();
            $table->unsignedInteger('berkas_ukuran')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamps();

            $table->foreign('region_id')->references('id')->on('tbl_regions')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('riwayat_desa');
    }
};
